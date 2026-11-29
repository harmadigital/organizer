<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Besides the Bendahara, the rest of the core team (Ketua, Wakil Ketua, Sekretaris) keeps
     * the budget and records income and expenses too. Every existing role of those kinds gets
     * finance.manage (new organizations get it from ProvisionDefaultCommitteeRoles). Additive;
     * the Komite / Pengawas is left out because a supervisor may not hold changing abilities.
     */
    private const KINDS = ['chair', 'deputy', 'secretary'];

    public function up(): void
    {
        $now = now();

        DB::table('committee_roles')
            ->whereIn('kind', self::KINDS)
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

    public function down(): void
    {
        DB::table('committee_role_abilities')
            ->where('ability', 'finance.manage')
            ->whereIn('committee_role_id', DB::table('committee_roles')->whereIn('kind', self::KINDS)->select('id'))
            ->delete();
    }
};
