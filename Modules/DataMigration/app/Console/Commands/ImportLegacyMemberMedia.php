<?php

namespace Modules\DataMigration\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Models\Organization;
use Modules\Core\Models\IdentificationType;
use Modules\DataMigration\Models\DataMigrationIssue;
use Modules\DataMigration\Models\DataMigrationRun;
use Modules\Member\Models\MemberDependant;
use Modules\Member\Models\UserIdentification;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class ImportLegacyMemberMedia extends Command
{
    protected $signature = 'datamigration:import-member-media
        {organization_id : Destination organization ID}
        {--execute : Copy media; without this option the command is a dry run}
        {--chunk=100 : Source row batch size}';

    protected $description = 'Copy legacy member profile photos and identification documents into Saflivo media storage.';

    private $legacy;
    private string $connectionName;
    private string $sourceRoot;
    private int $organizationId;
    private bool $dryRun;
    private DataMigrationRun $run;

    private array $counts = [
        'source_users' => 0,
        'source_dependants' => 0,
        'profile_photos_found' => 0,
        'identification_documents_found' => 0,
        'would_copy' => 0,
        'copied' => 0,
        'resized' => 0,
        'skipped_missing_source' => 0,
        'skipped_unmapped_target' => 0,
        'skipped_already_imported' => 0,
        'skipped_existing_destination' => 0,
        'skipped_invalid_reference' => 0,
        'failed' => 0,
    ];

    public function handle(): int
    {
        $this->organizationId = (int) $this->argument('organization_id');
        $this->dryRun = ! $this->option('execute');
        $chunk = max(1, min(500, (int) $this->option('chunk')));
        $this->connectionName = (string) config('datamigration.legacy_connection', 'legacy');
        $this->sourceRoot = rtrim((string) config('datamigration.legacy_media_path', ''), DIRECTORY_SEPARATOR);

        if (! Organization::query()->whereKey($this->organizationId)->exists()) {
            $this->components->error('Destination organization was not found.');
            return self::FAILURE;
        }

        if ($this->sourceRoot === '' || ! is_dir($this->sourceRoot)) {
            $this->components->error('Legacy media directory is not configured or does not exist. Set DATA_MIGRATION_LEGACY_MEDIA_PATH to Saradhi storage/app/public.');
            return self::FAILURE;
        }

        try {
            $this->legacy = DB::connection($this->connectionName);
            $this->legacy->getPdo();

            foreach (['users', 'members', 'member_details', 'member_dependents'] as $table) {
                if (! $this->legacy->getSchemaBuilder()->hasTable($table)) {
                    throw new \RuntimeException("Legacy table [{$table}] is missing.");
                }
            }

            foreach (['users', 'data_migration_mappings', 'data_migration_runs', 'data_migration_issues', 'user_identifications', 'member_dependants', 'identification_types', 'media'] as $table) {
                if (! DB::getSchemaBuilder()->hasTable($table)) {
                    throw new \RuntimeException("Saflivo table [{$table}] is missing. Run Saflivo migrations first.");
                }
            }
        } catch (Throwable $e) {
            $this->components->error('Preflight failed: '.$e->getMessage());
            return self::FAILURE;
        }

        $this->run = DataMigrationRun::query()->create([
            'organization_id' => $this->organizationId,
            'source_connection' => $this->connectionName,
            'status' => 'running',
            'is_dry_run' => $this->dryRun,
            'options' => [
                'entity' => 'member_media',
                'chunk_size' => $chunk,
                'avatar_size' => '300x300 center-crop JPEG',
                'identification_image_max_edge' => 2000,
                'identification_image_quality' => 85,
                'pdf_policy' => 'copy unchanged',
                'profile_photo_disk' => 'public',
                'identification_document_disk' => 'local',
            ],
            'started_at' => now(),
        ]);

        $this->counts['source_users'] = (int) $this->legacy->table('users')->count();
        $this->counts['source_dependants'] = (int) $this->legacy->table('member_dependents')->count();

        $this->components->info(($this->dryRun ? 'Dry run' : 'Copy')." started for {$this->counts['source_users']} users and {$this->counts['source_dependants']} dependant rows.");

        $this->legacy->table('users')->select('id', 'avatar')->orderBy('id')->chunkById($chunk, function ($rows): void {
            foreach ($rows as $row) {
                $this->attempt('users', (string) $row->id, fn () => $this->copyUserMedia($row));
            }
        });

        $this->legacy->table('member_dependents')->select('id', 'avatar')->orderBy('id')->chunkById($chunk, function ($rows): void {
            foreach ($rows as $row) {
                $this->attempt('member_dependents', (string) $row->id, fn () => $this->copyDependantAvatar($row));
            }
        });

        $status = $this->counts['failed'] > 0 ? 'completed_with_issues' : 'completed';
        $this->run->update([
            'status' => $status,
            'summary' => $this->counts,
            'completed_at' => now(),
        ]);

        $this->newLine();
        $this->table(['Metric', 'Count'], collect($this->counts)->map(fn ($v, $k) => [$k, $v])->values()->all());
        $this->line('Migration run ID: '.$this->run->id);

        if ($this->dryRun) {
            $this->components->warn('Dry run only. No media files or identification records were written. Migration run and issue records were written.');
        } elseif ($this->counts['failed'] > 0) {
            $this->components->warn('Media copy completed with errors. Review data_migration_issues.');
        } else {
            $this->components->success('Legacy member media copy completed.');
        }

        return $this->counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function copyUserMedia(object $source): void
    {
        $userId = (string) $source->id;
        $targetId = $this->mappedTargetId('users', $userId);
        if (! $targetId) {
            $this->counts['skipped_unmapped_target']++;
            return;
        }

        $user = User::query()->find($targetId);
        if (! $user) {
            $this->counts['skipped_unmapped_target']++;
            return;
        }

        $this->copyOne(
            reference: $source->avatar ?? null,
            sourceTable: 'users',
            sourceId: $userId,
            field: 'avatar',
            target: $user,
            collection: 'profile-photo',
            category: 'avatar',
        );

        $detail = $this->legacy->table('member_details')->where('user_id', $userId)->first();
        if (! $detail) {
            return;
        }

        foreach ([
            'photo_civil_id_front' => ['type' => 'civil_id', 'side' => 'front'],
            'photo_civil_id_back' => ['type' => 'civil_id', 'side' => 'back'],
            'photo_passport_front' => ['type' => 'passport', 'side' => 'front'],
            'photo_passport_back' => ['type' => 'passport', 'side' => 'back'],
        ] as $field => $document) {
            $reference = $detail->{$field} ?? null;
            if ($this->blankReference($reference)) {
                continue;
            }

            $this->counts['identification_documents_found']++;
            // Legacy Saradhi uses "civil_id", while Saflivo generates the
            // identification type slug "civil-id". Keep the legacy field
            // mapping semantic and resolve it to Saflivo's canonical slug.
            $identificationTypeCode = $document['type'] === 'civil_id'
                ? 'civil-id'
                : $document['type'];

            $type = IdentificationType::query()->where('code', $identificationTypeCode)->first();
            if (! $type) {
                $this->recordIssue('member_details', $userId, 'identification_type_missing', "Saflivo identification type [{$document['type']}] is missing.", ['field' => $field]);
                $this->counts['failed']++;
                continue;
            }

            $identification = UserIdentification::query()->firstOrNew([
                'user_id' => $targetId,
                'identification_type_id' => $type->id,
            ]);
            if (! $identification->exists && ! $this->dryRun) {
                $identification->identification_number = $document['type'] === 'civil_id'
                    ? ($detail->civil_id ?? null)
                    : ($detail->passport_no ?? null);
                $identification->expires_at = $document['type'] === 'passport'
                    ? ($detail->passport_expiry ?? null)
                    : null;
                $identification->metadata = ['legacy_source' => ['connection' => $this->connectionName, 'table' => 'member_details', 'user_id' => $userId]];
                $identification->save();
            }

            if ($this->dryRun) {
                $this->inspectOnly($reference, 'member_details', $userId, $field);
                continue;
            }

            if (! $identification->exists) {
                $identification->refresh();
            }

            $this->copyOne(
                reference: $reference,
                sourceTable: 'member_details',
                sourceId: $userId,
                field: $field,
                target: $identification,
                collection: 'identification-documents',
                category: 'identity',
                customProperties: ['document_side' => $document['side'], 'legacy_field' => $field],
            );
        }
    }

    private function copyDependantAvatar(object $source): void
    {
        $sourceId = (string) $source->id;
        $targetId = $this->mappedTargetId('member_dependents', $sourceId);
        if (! $targetId) {
            if (! $this->blankReference($source->avatar ?? null)) {
                $this->counts['skipped_unmapped_target']++;
            }
            return;
        }

        $dependant = MemberDependant::query()
            ->where('organization_id', $this->organizationId)
            ->find($targetId);

        if (! $dependant) {
            $this->counts['skipped_unmapped_target']++;
            return;
        }

        $retainedSourceIds = data_get($dependant->metadata, 'legacy_source.source_ids', []);
        if (is_array($retainedSourceIds) && $retainedSourceIds !== []) {
            $retainedSourceId = (string) end($retainedSourceIds);
            if ($sourceId !== $retainedSourceId) {
                return;
            }
        }

        $this->copyOne(
            reference: $source->avatar ?? null,
            sourceTable: 'member_dependents',
            sourceId: $sourceId,
            field: 'avatar',
            target: $dependant,
            collection: 'profile-photo',
            category: 'avatar',
        );
    }

    private function copyOne(
        mixed $reference,
        string $sourceTable,
        string $sourceId,
        string $field,
        object $target,
        string $collection,
        string $category,
        array $customProperties = [],
    ): void {
        if ($this->blankReference($reference)) {
            return;
        }

        if ($category === 'avatar') {
            $this->counts['profile_photos_found']++;
        }

        $existing = $target->getMedia($collection)->first(function (Media $media) use ($sourceTable, $sourceId, $field): bool {
            return $media->getCustomProperty('legacy_source_table') === $sourceTable
                && (string) $media->getCustomProperty('legacy_source_id') === $sourceId
                && $media->getCustomProperty('legacy_field') === $field;
        });
        if ($existing) {
            $this->counts['skipped_already_imported']++;
            return;
        }

        // Never replace a destination avatar or an already attached document side.
        $destinationMedia = $target->getMedia($collection);
        $alreadyOccupied = $category === 'avatar'
            ? $destinationMedia->isNotEmpty()
            : (isset($customProperties['document_side']) && $destinationMedia->contains(
                fn (Media $media): bool => $media->getCustomProperty('document_side') === $customProperties['document_side']
            ));

        if ($alreadyOccupied) {
            $this->counts['skipped_existing_destination']++;
            return;
        }

        $sourcePath = $this->resolveSourcePath($reference);
        if (! $sourcePath) {
            $this->counts['skipped_invalid_reference']++;
            $this->recordIssue($sourceTable, $sourceId, 'invalid_media_reference', 'The legacy media reference is not a safe filename under the configured legacy media directory.', ['field' => $field, 'reference' => (string) $reference]);
            return;
        }

        if (! is_file($sourcePath)) {
            $this->counts['skipped_missing_source']++;
            $this->recordIssue($sourceTable, $sourceId, 'media_source_missing', 'The referenced legacy media file does not exist.', ['field' => $field, 'reference' => basename($sourcePath)]);
            return;
        }

        if ($this->dryRun) {
            $this->counts['would_copy']++;
            return;
        }

        $temporaryPath = null;
        try {
            $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
            $mime = mime_content_type($sourcePath) ?: '';
            if ($category === 'avatar' || str_starts_with($mime, 'image/')) {
                $temporaryPath = $this->prepareImage($sourcePath, $category === 'avatar');
                $this->counts['resized']++;
                $fileName = pathinfo($sourcePath, PATHINFO_FILENAME).'.jpg';
            } else {
                $temporaryPath = $sourcePath;
                $fileName = basename($sourcePath);
            }

            $properties = array_merge($customProperties, [
                'legacy_source_table' => $sourceTable,
                'legacy_source_id' => $sourceId,
                'legacy_field' => $field,
                'legacy_filename' => basename($sourcePath),
            ]);

            $adder = $target->addMedia($temporaryPath)
                ->preservingOriginal()
                ->usingFileName($fileName)
                ->withCustomProperties($properties);

            $adder->toMediaCollection($collection);
            $this->counts['copied']++;
        } finally {
            if ($temporaryPath && $temporaryPath !== $sourcePath && is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    private function inspectOnly(mixed $reference, string $sourceTable, string $sourceId, string $field): void
    {
        $sourcePath = $this->resolveSourcePath($reference);
        if (! $sourcePath) {
            $this->counts['skipped_invalid_reference']++;
            $this->recordIssue($sourceTable, $sourceId, 'invalid_media_reference', 'The legacy media reference is not a safe filename under the configured legacy media directory.', ['field' => $field, 'reference' => (string) $reference]);
        } elseif (! is_file($sourcePath)) {
            $this->counts['skipped_missing_source']++;
            $this->recordIssue($sourceTable, $sourceId, 'media_source_missing', 'The referenced legacy media file does not exist.', ['field' => $field, 'reference' => basename($sourcePath)]);
        } else {
            $this->counts['would_copy']++;
        }
    }

    private function prepareImage(string $sourcePath, bool $avatar): string
    {
        if (! extension_loaded('gd')) {
            throw new \RuntimeException('PHP GD extension is required to resize legacy images.');
        }

        $bytes = file_get_contents($sourcePath);
        $image = $bytes === false ? false : @imagecreatefromstring($bytes);
        if (! $image) {
            throw new \RuntimeException('Unable to decode image file: '.basename($sourcePath));
        }

        $width = imagesx($image);
        $height = imagesy($image);
        if ($width < 1 || $height < 1) {
            imagedestroy($image);
            throw new \RuntimeException('Image has invalid dimensions: '.basename($sourcePath));
        }

        if ($avatar) {
            $side = min($width, $height);
            $srcX = (int) floor(($width - $side) / 2);
            $srcY = (int) floor(($height - $side) / 2);
            $dest = imagecreatetruecolor(300, 300);
            $background = imagecolorallocate($dest, 255, 255, 255);
            imagefill($dest, 0, 0, $background);
            imagecopyresampled($dest, $image, 0, 0, $srcX, $srcY, 300, 300, $side, $side);
        } else {
            $scale = min(1, 2000 / max($width, $height));
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));
            $dest = imagecreatetruecolor($newWidth, $newHeight);
            $background = imagecolorallocate($dest, 255, 255, 255);
            imagefill($dest, 0, 0, $background);
            imagecopyresampled($dest, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        }

        $temp = tempnam(sys_get_temp_dir(), 'saflivo-media-');
        if ($temp === false) {
            imagedestroy($image);
            imagedestroy($dest);
            throw new \RuntimeException('Unable to create temporary image file.');
        }

        $saved = imagejpeg($dest, $temp, 85);
        imagedestroy($image);
        imagedestroy($dest);

        if (! $saved) {
            @unlink($temp);
            throw new \RuntimeException('Unable to write resized JPEG: '.basename($sourcePath));
        }

        return $temp;
    }

    private function resolveSourcePath(mixed $reference): ?string
    {
        $reference = trim((string) $reference);
        if ($reference === '' || $reference === 'images' || str_contains($reference, "\0")) {
            return null;
        }

        $basename = basename(str_replace('\\', '/', $reference));
        if ($basename === '' || $basename === '.' || $basename === '..') {
            return null;
        }

        $root = realpath($this->sourceRoot);
        if ($root === false) {
            return null;
        }

        $candidatePath = $root.DIRECTORY_SEPARATOR.$basename;
        $candidate = realpath($candidatePath);

        // Reject symlinks that resolve outside the configured legacy images directory.
        if ($candidate !== false && ! str_starts_with($candidate, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }

        // Keep the unresolved path so a missing file can be reported distinctly.
        return $candidate !== false ? $candidate : $candidatePath;
    }

    private function mappedTargetId(string $sourceTable, string $sourceId): ?int
    {
        $mapping = DB::table('data_migration_mappings')
            ->where('organization_id', $this->organizationId)
            ->where('source_connection', $this->connectionName)
            ->where('source_table', $sourceTable)
            ->where('source_id', $sourceId)
            ->first();

        if (! $mapping) {
            return null;
        }

        return (int) $mapping->target_id;
    }

    private function blankReference(mixed $value): bool
    {
        $value = trim((string) $value);
        return $value === '' || $value === 'images';
    }

    private function attempt(string $sourceTable, string $sourceId, callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            $this->counts['failed']++;
            $this->recordIssue($sourceTable, $sourceId, 'media_copy_failed', $exception->getMessage());
        }
    }

    private function recordIssue(string $table, string $sourceId, string $code, string $message, array $details = []): void
    {
        DataMigrationIssue::query()->create([
            'migration_run_id' => $this->run->id,
            'entity' => 'member_media',
            'source_table' => $table,
            'source_id' => $sourceId,
            'issue_code' => $code,
            'severity' => 'warning',
            'message' => Str::limit($message, 4000),
            'details' => $details ?: null,
            'status' => 'open',
        ]);
    }
}
