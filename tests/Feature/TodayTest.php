<?php

namespace Tests\Feature;

use App\Actions\Meetings\SaveMeeting;
use App\Actions\Work\CompleteTask;
use App\Enums\CommitteeRoleKind;
use App\Models\Division;
use App\Models\Event;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\BuildsCommittees;
use Tests\Concerns\BuildsWork;
use Tests\TestCase;

/**
 * "Hari Ini" (the home page): a person's own open tasks with Tandai Selesai, the coming week
 * and their events. Open to everyone who signs in, and installable as an app (PWA).
 */
class TodayTest extends TestCase
{
    use BuildsCommittees;
    use BuildsWork;
    use LazilyRefreshDatabase;

    private Event $event;

    private Division $acara;

    private User $worker;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 03:00:00'); // Selasa 10.00 WIB
        $this->setUpCommittees();
        $this->event = $this->makeEvent();
        $this->acara = $this->makeDivision($this->event, 'Seksi Acara');
        $this->worker = User::factory()->create(['name' => 'Priskila']);
        $this->seat($this->worker, $this->event, CommitteeRoleKind::DivisionMember, $this->acara);
        $this->other = User::factory()->create();
        $this->seat($this->other, $this->event, CommitteeRoleKind::DivisionMember, $this->acara);
    }

    private function taskFor(User $owner, string $title, ?string $dueOn, array $collaborators = []): void
    {
        $this->makeTask($this->event, [
            'title' => $title,
            'division_id' => $this->acara->id,
            'due_on' => $dueOn,
            'owner_membership_id' => $this->membershipOf($owner, $this->event)->id,
        ], array_map(fn (User $person) => $this->membershipOf($person, $this->event), $collaborators));
    }

    public function test_a_committee_member_without_organization_roles_opens_hari_ini(): void
    {
        $this->assertFalse($this->worker->can('dashboard.view'));

        $this->actingAs($this->worker)->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Selamat pagi, Priskila')
            ->assertSee('Selasa, 1 Desember 2026')
            ->assertSee('<span class="menu-title">Hari Ini</span>', false);
    }

    public function test_my_open_tasks_come_late_first_then_by_deadline_and_others_tasks_stay_out(): void
    {
        $this->taskFor($this->worker, 'Tanpa tenggat', null);
        $this->taskFor($this->worker, 'Cetak liturgi', '2026-12-03');
        $this->taskFor($this->other, 'Jadwal kolektan', '2026-11-28', [$this->worker]);
        $this->taskFor($this->worker, 'Konfirmasi pemusik', '2026-12-01');
        $this->taskFor($this->other, 'Bukan tugas saya', '2026-11-20');
        $this->taskFor($this->worker, 'Sudah beres', '2026-11-25');
        $this->app->make(CompleteTask::class)->handle($this->event->tasks()->where('title', 'Sudah beres')->sole(), 'Beres.', [], $this->organizer);

        $html = $this->actingAs($this->worker)->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('4 tugas belum selesai')
            ->assertSeeInOrder(['Jadwal kolektan', 'Terlambat 3 hari', 'Konfirmasi pemusik', 'Hari ini', 'Cetak liturgi', '2 hari lagi', 'Tanpa tenggat'])
            ->assertSee('data-today-complete', false)
            ->getContent();

        // Only the task list; the lonceng may still mention a task that was assigned earlier.
        $taskList = substr($html, strpos($html, 'data-today-tasks'), strpos($html, 'Jadwal Seminggu') - strpos($html, 'data-today-tasks'));
        $this->assertStringNotContainsString('Bukan tugas saya', $taskList);
        $this->assertStringNotContainsString('Sudah beres', $taskList);
        $this->assertSame(4, substr_count($taskList, 'data-today-task='));
    }

    public function test_the_coming_week_shows_meetings_but_not_deadlines(): void
    {
        $this->taskFor($this->worker, 'Cetak liturgi', '2026-12-03');
        $this->app->make(SaveMeeting::class)->handle($this->event, new Meeting, [
            'title' => 'Rapat seksi acara', 'meets_on' => '2026-12-04', 'starts_at' => '19:00', 'division_id' => $this->acara->id,
        ], $this->organizer);

        $this->actingAs($this->worker)->get(route('dashboard.index'))
            ->assertOk()
            ->assertSeeInOrder(['Jadwal Seminggu', 'Jumat, 4 Desember', 'Rapat seksi acara', 'Notifikasi'])
            ->assertDontSee('Tenggat: Cetak liturgi')
            ->assertSee('Event Saya')
            ->assertSee('Perayaan Natal 2026');
    }

    public function test_someone_outside_any_committee_sees_a_friendly_empty_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Anda belum menjadi panitia aktif')
            ->assertDontSee('Event Saya');
    }

    public function test_the_app_can_be_installed_and_keeps_no_committee_data_offline(): void
    {
        $this->actingAs($this->worker)->get(route('dashboard.index'))
            ->assertSee('rel="manifest"', false)
            ->assertSee('apple-touch-icon', false)
            ->assertSee('assets/js/organizer/pwa.js', false);

        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path($icon['src']));
        }

        $worker = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("'logout'", $worker);
        $this->assertFileExists(public_path('offline.html'));
    }
}
