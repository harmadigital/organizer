<?php

namespace Tests\Feature\Events;

use App\Actions\Events\SaveEvent;
use App\Actions\Finance\SaveBudgetItem;
use App\Actions\Finance\SaveFinanceTransaction;
use App\Actions\Meetings\SaveMeeting;
use App\Actions\Work\CompleteTask;
use App\Enums\CommitteeRoleKind;
use App\Enums\EventStatus;
use App\Enums\FinanceKind;
use App\Enums\TaskStatus;
use App\Enums\WorkProgramStatus;
use App\Models\BudgetItem;
use App\Models\Event;
use App\Models\FinanceTransaction;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\BuildsCommittees;
use Tests\Concerns\BuildsWork;
use Tests\TestCase;

/**
 * "Salin untuk tahun depan": next year's event starts from this year's structure and plan,
 * without this year's people, meetings and money.
 */
class CopyEventTest extends TestCase
{
    use BuildsCommittees;
    use BuildsWork;
    use LazilyRefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCommittees();
        $this->event = $this->app->make(SaveEvent::class)->handle(new Event, ['name' => 'Perayaan Natal 2026', 'starts_on' => '2026-12-24', 'ends_on' => '2026-12-25'], [], $this->organizer, [
            ['title' => 'Ibadah Malam Natal', 'starts_on' => '2026-12-24', 'ends_on' => '2026-12-24', 'starts_at' => '19:00', 'ends_at' => '21:00', 'location' => 'Gedung gereja'],
            ['title' => 'Ibadah Natal', 'starts_on' => '2026-12-25', 'ends_on' => '2026-12-25', 'starts_at' => '08:00', 'ends_at' => null, 'location' => null],
        ]);
    }

    private function copy(User $actor, array $data = [])
    {
        return $this->actingAs($actor)->postJson(route('events.copy', $this->event), ['name' => 'Perayaan Natal 2027', 'starts_on' => '2027-12-24', ...$data]);
    }

    public function test_next_years_event_starts_from_this_years_structure_and_plan_without_its_people_or_money(): void
    {
        $acara = $this->makeDivision($this->event, 'Seksi Acara');
        $this->makeDivision($this->event, 'Sub-seksi Musik', $acara);
        $worker = User::factory()->create();
        $this->seat($worker, $this->event, CommitteeRoleKind::DivisionMember, $acara);
        $program = $this->makeProgram($acara, ['title' => 'Persiapan liturgi', 'starts_on' => '2026-11-01', 'ends_on' => '2026-12-20']);
        $parent = $this->makeTask($this->event, ['title' => 'Siapkan liturgi', 'division_id' => $acara->id, 'work_program_id' => $program->id, 'due_on' => '2026-12-15', 'owner_membership_id' => $this->membershipOf($worker, $this->event)->id]);
        $child = $this->makeTask($this->event, ['title' => 'Cetak liturgi', 'division_id' => $acara->id, 'parent_id' => $parent->id, 'due_on' => '2026-12-20']);
        $this->app->make(CompleteTask::class)->handle($child, 'Sudah dicetak.', [], $this->organizer);
        $pos = $this->app->make(SaveBudgetItem::class)->handle($this->event, new BudgetItem, ['title' => 'Liturgi', 'amount' => 2000000], $acara->id, null, $this->organizer);
        $this->app->make(SaveBudgetItem::class)->handle($this->event, new BudgetItem, ['title' => 'Cetak', 'amount' => 1200000], null, $pos->id, $this->organizer);
        $this->app->make(SaveFinanceTransaction::class)->handle($this->event, new FinanceTransaction, FinanceKind::Expense, ['occurred_on' => '2026-12-01', 'description' => 'Cetak', 'amount' => 1000000, 'party' => null, 'notes' => null], $pos->id, null, [], $this->organizer);
        $this->app->make(SaveMeeting::class)->handle($this->event, new Meeting, ['title' => 'Rapat pleno', 'meets_on' => '2026-11-10', 'starts_at' => '19:00'], $this->organizer);
        $this->event->roleRules()->where('committee_role_id', $this->role(CommitteeRoleKind::Supervisor)->id)->update(['is_required' => false]);

        $url = $this->copy($this->organizer)->assertCreated()->json('data.url');

        $copy = Event::query()->where('name', 'Perayaan Natal 2027')->sole();
        $this->assertSame(route('events.overview', $copy), $url);
        $this->assertSame([EventStatus::Draft, '2027-12-24', '2027-12-25'], [$copy->status, $copy->starts_on->toDateString(), $copy->ends_on->toDateString()]);
        $this->assertSame(
            [['Ibadah Malam Natal', '2027-12-24', '19:00'], ['Ibadah Natal', '2027-12-25', '08:00']],
            $copy->sessions()->get()->map(fn ($session) => [$session->title, $session->starts_on->toDateString(), substr($session->starts_at, 0, 5)])->all(),
        );
        $this->assertFalse($copy->roleRules()->where('committee_role_id', $this->role(CommitteeRoleKind::Supervisor)->id)->value('is_required'));

        $musik = $copy->divisions()->where('name', 'Sub-seksi Musik')->sole();
        $this->assertSame('Seksi Acara', $musik->parent->name);

        $copiedProgram = $copy->programs()->sole();
        $this->assertSame([WorkProgramStatus::Draft, '2027-11-01', null], [$copiedProgram->status, $copiedProgram->starts_on->toDateString(), $copiedProgram->pic_membership_id]);

        $copiedParent = $copy->tasks()->where('title', 'Siapkan liturgi')->sole();
        $copiedChild = $copy->tasks()->where('title', 'Cetak liturgi')->sole();
        $this->assertSame([TaskStatus::Todo, null, '2027-12-15', $copiedProgram->id], [$copiedParent->status, $copiedParent->owner_membership_id, $copiedParent->due_on->toDateString(), $copiedParent->work_program_id]);
        $this->assertSame([TaskStatus::Todo, null, $copiedParent->id], [$copiedChild->status, $copiedChild->result, $copiedChild->parent_id]);

        $copiedPos = $copy->budgetItems()->whereNull('parent_id')->sole();
        $this->assertSame([2000000, 'Seksi Acara'], [$copiedPos->amount, $copiedPos->division->name]);
        $this->assertSame(['Cetak' => 1200000], $copy->budgetItems()->where('parent_id', $copiedPos->id)->pluck('amount', 'title')->all());

        $this->assertSame(0, $copy->memberships()->count());
        $this->assertSame(0, $copy->meetings()->count());
        $this->assertSame(0, $copy->transactions()->count());
        $this->assertSame(1, $this->event->transactions()->count());
    }

    public function test_only_people_who_may_create_events_copy_one_and_the_form_is_checked(): void
    {
        $worker = User::factory()->create();
        $this->seat($worker, $this->event, CommitteeRoleKind::DivisionMember, $this->makeDivision($this->event));

        $this->copy($worker)->assertForbidden();
        $this->copy($this->organizer, ['name' => '', 'starts_on' => '24-12-2027'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'starts_on']);
        $this->assertSame(1, Event::query()->count());
    }
}
