<?php

namespace Modules\DataMigration\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\Organization;
use Modules\Member\Models\MemberDependant;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

use Throwable;

class RestoreMissingMemberAvatars extends Command
{
    protected $signature = 'datamigration:restore-missing-member-avatars
        {organization_id : Destination organization ID}
        {--execute : Restore missing avatar files; without this option the command is a dry run}
        {--chunk=100 : Number of media records processed per batch}';

    protected $description = 'Restore missing legacy member avatar files while preserving existing media records.';

    private string $sourceRoot;

    private bool $dryRun;

    private array $counts = [
        'records_checked' => 0,
        'would_restore' => 0,
        'restored' => 0,
        'skipped_existing_file' => 0,
        'skipped_missing_source' => 0,
        'skipped_invalid_source' => 0,
        'failed' => 0,
    ];

    public function handle(): int
    {
        $organizationId = (int) $this->argument('organization_id');
        $this->dryRun = ! $this->option('execute');

        $chunk = max(1, min(500, (int) $this->option('chunk')));

        $this->sourceRoot = rtrim(
            (string) config('datamigration.legacy_media_path', ''),
            DIRECTORY_SEPARATOR
        );

        if (! Organization::query()->whereKey($organizationId)->exists()) {
            $this->components->error('Organization was not found.');

            return self::FAILURE;
        }

        if ($this->sourceRoot === '' || ! is_dir($this->sourceRoot)) {
            $this->components->error(
                'Legacy media directory is not configured or does not exist.'
            );

            return self::FAILURE;
        }

        $disk = Storage::disk('public');

        $this->components->info(
            ($this->dryRun ? 'Dry run' : 'Restore')
            ." started for organization {$organizationId}."
        );

        $query = Media::query()
            ->where('collection_name', 'profile-photo')
            ->where('disk', 'public')
            ->whereIn('model_type', [
                User::class,
                MemberDependant::class,
            ])
            ->where('custom_properties->legacy_field', 'avatar')
            ->where(function ($query) use ($organizationId) {
                $query->where(function ($query) use ($organizationId) {
                    $query->where('model_type', User::class)
                        ->whereIn('model_id', function ($subquery) use ($organizationId) {
                            $subquery->select('user_id')
                                ->from('members')
                                ->where('organization_id', $organizationId);
                        });
                })->orWhere(function ($query) use ($organizationId) {
                    $query->where('model_type', MemberDependant::class)
                        ->whereIn('model_id', function ($subquery) use ($organizationId) {
                            $subquery->select('id')
                                ->from('member_dependants')
                                ->where('organization_id', $organizationId);
                        });
                });
            })
            ->orderBy('id');

        $query->chunkById($chunk, function ($mediaRecords) use ($disk): void {
            foreach ($mediaRecords as $media) {
                $this->restoreOne($media, $disk);
            }
        });

        $this->newLine();

        $this->table(
            ['Metric', 'Count'],
            collect($this->counts)
                ->map(fn ($value, $key) => [$key, $value])
                ->values()
                ->all()
        );

        if ($this->dryRun) {
            $this->components->warn(
                'Dry run only. No files were written. '
                .'Run again with --execute to restore missing avatars.'
            );
        } elseif ($this->counts['failed'] > 0) {
            $this->components->warn(
                'Avatar restoration completed with errors. Review the output.'
            );
        } else {
            $this->components->success(
                'Missing member avatars restored successfully.'
            );
        }

        return $this->counts['failed'] > 0
            ? self::FAILURE
            : self::SUCCESS;
    }

    private function restoreOne(Media $media, $disk): void
    {
        $this->counts['records_checked']++;

        try {
            $relativePath = $media->getPathRelativeToRoot();

            if ($disk->exists($relativePath)) {
                $this->counts['skipped_existing_file']++;

                return;
            }

            $legacyFilename = $media->getCustomProperty('legacy_filename');

            if (! is_string($legacyFilename) || trim($legacyFilename) === '') {
                $this->counts['skipped_invalid_source']++;

                $this->warn("Media ID {$media->id}: legacy filename is missing.");

                return;
            }

            $filename = basename(str_replace('\\', '/', $legacyFilename));

            if (
                $filename === ''
                || $filename === '.'
                || $filename === '..'
                || $filename !== $legacyFilename
            ) {
                $this->counts['skipped_invalid_source']++;

                $this->warn("Media ID {$media->id}: invalid legacy filename.");

                return;
            }

            $sourcePath = $this->sourceRoot
                .DIRECTORY_SEPARATOR
                .$filename;

            $realSource = realpath($sourcePath);
            $realRoot = realpath($this->sourceRoot);

            if (
                $realSource === false
                || $realRoot === false
                || ! str_starts_with(
                    $realSource,
                    $realRoot.DIRECTORY_SEPARATOR
                )
            ) {
                $this->counts['skipped_invalid_source']++;

                $this->warn("Media ID {$media->id}: invalid source path.");

                return;
            }

            if (! is_file($realSource)) {
                $this->counts['skipped_missing_source']++;

                $this->warn(
                    "Media ID {$media->id}: source file not found ({$filename})."
                );

                return;
            }

            if ($this->dryRun) {
                $this->counts['would_restore']++;

                return;
            }

            $temporaryPath = null;

            try {
                $temporaryPath = $this->prepareAvatarImage($realSource);

                $destinationPath = $media->getPath();

                $directory = dirname($destinationPath);

                if (! is_dir($directory)) {
                    if (! mkdir($directory, 0770, true) && ! is_dir($directory)) {
                        throw new \RuntimeException(
                            "Unable to create media directory for media ID {$media->id}."
                        );
                    }
                }

                if (is_file($destinationPath)) {
                    $this->counts['skipped_existing_file']++;

                    return;
                }

                if (! copy($temporaryPath, $destinationPath)) {
                    throw new \RuntimeException(
                        "Unable to restore media ID {$media->id}."
                    );
                }

                $this->counts['restored']++;
            } finally {
                if ($temporaryPath && is_file($temporaryPath)) {
                    @unlink($temporaryPath);
                }
            }
        } catch (Throwable $exception) {
            $this->counts['failed']++;

            $this->error(
                "Media ID {$media->id}: ".$exception->getMessage()
            );
        }
    }

    private function prepareAvatarImage(string $sourcePath): string
    {
        if (! extension_loaded('gd')) {
            throw new \RuntimeException(
                'PHP GD extension is required to resize avatar images.'
            );
        }

        $bytes = file_get_contents($sourcePath);

        $image = $bytes === false
            ? false
            : @imagecreatefromstring($bytes);

        if (! $image) {
            throw new \RuntimeException(
                'Unable to decode image: '.basename($sourcePath)
            );
        }

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width < 1 || $height < 1) {
            imagedestroy($image);

            throw new \RuntimeException(
                'Image has invalid dimensions: '.basename($sourcePath)
            );
        }

        $side = min($width, $height);

        $srcX = (int) floor(($width - $side) / 2);
        $srcY = (int) floor(($height - $side) / 2);

        $destination = imagecreatetruecolor(300, 300);

        $background = imagecolorallocate($destination, 255, 255, 255);

        imagefill($destination, 0, 0, $background);

        imagecopyresampled(
            $destination,
            $image,
            0,
            0,
            $srcX,
            $srcY,
            300,
            300,
            $side,
            $side
        );

        $temporaryPath = tempnam(sys_get_temp_dir(), 'avatar-restore-');

        if ($temporaryPath === false) {
            imagedestroy($image);
            imagedestroy($destination);

            throw new \RuntimeException(
                'Unable to create temporary image file.'
            );
        }

        $saved = imagejpeg($destination, $temporaryPath, 85);

        imagedestroy($image);
        imagedestroy($destination);

        if (! $saved) {
            @unlink($temporaryPath);

            throw new \RuntimeException(
                'Unable to write resized avatar image.'
            );
        }

        return $temporaryPath;
    }
}
