<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The Bendahara belongs to the core team, which changes and finishes anyone's task. Every
     * existing Bendahara role gets task.manage (new organizations get it from
     * ProvisionDefaultCommitteeRoles). Additive only.
     */
    public function up(): void
    {
        $now = now();

        DB::table('committee_roles')
            ->where('kind', 'treasurer')
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('committee_role_abilities')
                ->whereColumn('committee_role_abilities.committee_role_id', 'committee_roles.id')
                ->where('committee_role_abilities.ability', 'task.manage'))
            ->pluck('id')
            ->each(fn (int $roleId) => DB::table('committee_role_abilities')->insert([
                'committee_role_id' => $roleId,
                'ability' => 'task.manage',
                'created_at' => $now,
                'updated_at' => $now,
            ]));
    }

    public function down(): void
    {
        DB::table('committee_role_abilities')
            ->where('ability', 'task.manage')
            ->whereIn('committee_role_id', DB::table('committee_roles')->where('kind', 'treasurer')->select('id'))
            ->delete();
    }
};
