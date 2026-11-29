<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The Bendahara keeps the event budget and records income and spending from now on: every
     * existing Bendahara role gets the new finance.manage ability (new organizations get it from
     * ProvisionDefaultCommitteeRoles). Additive; roles that already have it are left alone.
     */
    public function up(): void
    {
        $now = now();

        DB::table('committee_roles')
            ->where('kind', 'treasurer')
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('committee_role_abilities')
                ->whereColumn('committee_role_abilities.committee_role_id', 'committee_roles.id')
                ->where('committee_role_abilities.ability', 'finance.manage'))
            ->pluck('id')
            ->each(fn (int $roleId) => DB::table('committee_role_abilities')->insert([
                'committee_role_id' => $roleId,
                'ability' => 'finance.manage',
                'created_at' => $now,
                'updated_at' => $now,
            ]));
    }

    /**
     * The ability did not exist before this migration, so every row of it can go.
     */
    public function down(): void
    {
        DB::table('committee_role_abilities')->where('ability', 'finance.manage')->delete();
    }
};
