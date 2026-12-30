<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A membership number identifies a family membership, so active spouse
     * member records may legitimately share the same number. Keep a regular
     * index for lookups while removing the per-member uniqueness constraint.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropUnique('members_org_number_unique');
            $table->index(
                ['organization_id', 'membership_number'],
                'members_org_membership_number_idx',
            );
        });
    }

    /**
     * This rollback restores the former constraint and will fail if duplicate
     * family numbers have already been imported or created.
     */
    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropIndex('members_org_membership_number_idx');
            $table->unique(
                ['organization_id', 'membership_number'],
                'members_org_number_unique',
            );
        });
    }
};
