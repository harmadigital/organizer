<?php

namespace Tests\Feature;

use App\Actions\Finance\SaveBudgetItem;
use App\Actions\Finance\SaveFinanceTransaction;
use App\Actions\Library\AddLibraryItems;
use App\Actions\Meetings\SaveMeeting;
use App\Actions\Meetings\SaveMinutes;
use App\Actions\Work\CompleteTask;
use App\Actions\Work\PostTaskComment;
use App\Enums\CommitteeRoleKind;
use App\Enums\FinanceKind;
use App\Models\BudgetItem;
use App\Models\Division;
use App\Models\Event;
use App\Models\FinanceTransaction;
use App\Models\Meeting;
use App\Models\User;
use App\Services\AppWorkspace;
use App\Services\FinanceAuthority;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\BuildsCommittees;
use Tests\Concerns\BuildsWork;
use Tests\TestCase;

/**
 * The phone app (/app): phones land in it, each role gets its own corner and quick actions,
 * and its screens follow the same access rules as the web.
 */
class MobileAppTest extends TestCase
{
    use BuildsCommittees;
    use BuildsWork;
    use LazilyRefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

    private const LAPTOP = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_6) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    private Event $event;

    private Division $acara;

    private Division $konsumsi;

    private User $treasurer;

    private User $secretary;

    private User $worker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 03:00:00'); // Selasa 10.00 WIB
        $this->setUpCommittees();
        $this->event = $this->makeEvent();
        $this->acara = $this->makeDivision($this->event, 'Seksi Acara');
        $this->konsumsi = $this->makeDivision($this->event, 'Seksi Konsumsi');
        $this->treasurer = User::factory()->create(['name' => 'Debora Bendahara']);
        $this->seat($this->treasurer, $this->event, CommitteeRoleKind::Treasurer);
        $this->secretary = User::factory()->create(['name' => 'Maria Sekretaris']);
        $this->seat($this->secretary, $this->event, CommitteeRoleKind::Secretary);
        $this->worker = User::factory()->create(['name' => 'Priskila Acara']);
        $this->seat($this->worker, $this->event, CommitteeRoleKind::DivisionMember, $this->acara);
    }

    public function test_a_phone_opening_the_home_page_lands_in_the_app_unless_the_person_chose_the_web(): void
    {
        $this->actingAs($this->worker)->withHeader('User-Agent', self::PHONE)
            ->get(route('dashboard.index'))
            ->assertRedirect(route('app.home'));

        $this->withHeader('User-Agent', self::PHONE)->get(route('app.web'))->assertRedirect(route('dashboard.index'));
        $this->withHeader('User-Agent', self::PHONE)->get(route('dashboard.index'))->assertOk()->assertSee('Hari Ini');

        $this->withSession([AppWorkspace::PREFERS_WEB_KEY => false])->withHeader('User-Agent', self::LAPTOP)
            ->get(route('dashboard.index'))
            ->assertOk();
    }

    public function test_beranda_shows_the_corner_of_each_role_and_nothing_more(): void
    {
        $this->actingAs($this->treasurer)->get(route('app.home'))
            ->assertOk()
            ->assertSee(route('app.events.cash', $this->event))
            ->assertSee(route('app.events.report', $this->event));

        $this->actingAs($this->worker)->get(route('app.home'))
            ->assertOk()
            ->assertSee(route('app.events.division', [$this->event, $this->acara]))
            ->assertSee(route('app.events.meetings', $this->event))
            ->assertDontSee(route('app.events.division', [$this->event, $this->konsumsi]))
            ->assertDontSee(route('app.events.cash', $this->event))
            ->assertDontSee(route('app.events.report', $this->event))
            ->assertDontSee('Catat pengeluaran')
            ->assertSee('Foto dokumentasi')
            ->assertSee('Selesaikan tugas');
    }

    public function test_the_role_screens_refuse_people_whose_role_does_not_reach_them(): void
    {
        $this->actingAs($this->worker)->get(route('app.events.report', $this->event))->assertForbidden();
        $this->actingAs($this->worker)->get(route('app.events.cash', $this->event))
            ->assertOk()
            ->assertDontSee('data-cash-sheet', false);

        $this->actingAs($this->treasurer)->get(route('app.events.cash', $this->event))
            ->assertOk()
            ->assertSee(route('events.finance.transactions.insert', $this->event))
            ->assertSee('data-cash-sheet', false);
        $this->actingAs($this->treasurer)->get(route('app.events.report', $this->event))->assertOk()->assertSee('Per seksi');
    }

    public function test_in_the_app_only_the_bendahara_keeps_the_cash(): void
    {
        $this->assertTrue($this->app->make(FinanceAuthority::class)->canManage($this->secretary, $this->event), 'The Sekretaris still keeps the money on the web.');

        $this->actingAs($this->secretary)->get(route('app.home'))
            ->assertOk()
            ->assertDontSee(route('app.events.cash', $this->event))
            ->assertDontSee('Catat pengeluaran')
            ->assertDontSee('Catat dana masuk');
        $this->actingAs($this->secretary)->get(route('app.events.cash', $this->event))
            ->assertOk()
            ->assertDontSee('data-cash-sheet', false);
    }

    public function test_kas_narrows_to_one_division_with_its_pos_and_expenses(): void
    {
        $record = function (FinanceKind $kind, string $description, int $amount, ?BudgetItem $pos, ?Division $division): void {
            $this->app->make(SaveFinanceTransaction::class)->handle($this->event, new FinanceTransaction, $kind, [
                'occurred_on' => '2026-11-28', 'description' => $description, 'amount' => $amount, 'party' => null, 'notes' => null,
            ], $pos?->id, $division?->id, [], $this->organizer);
        };
        $nasi = $this->app->make(SaveBudgetItem::class)->handle($this->event, new BudgetItem, ['title' => 'Nasi kotak gladi', 'amount' => 1500000], $this->konsumsi->id, null, $this->organizer);
        $record(FinanceKind::Expense, 'Bayar katering gladi', 900000, $nasi, null);
        $record(FinanceKind::Expense, 'Beli kertas HVS', 400000, null, $this->acara);
        $record(FinanceKind::Income, 'Persembahan khusus', 5000000, null, null);

        $this->actingAs($this->treasurer)->get(route('app.events.cash', [$this->event, 'seksi' => $this->konsumsi->id]))
            ->assertOk()
            ->assertSeeInOrder(['Seksi Konsumsi', 'Rp1.500.000', 'Rp900.000', 'Sisa', 'Rp600.000', 'Pos anggaran', 'Nasi kotak gladi', 'Pengeluaran Seksi Konsumsi', 'Bayar katering gladi'])
            ->assertDontSee('Beli kertas HVS')
            ->assertDontSee('Persembahan khusus')
            ->assertSee('value="'.$this->konsumsi->id.'" selected', false);

        $this->actingAs($this->treasurer)->get(route('app.events.cash', $this->event))
            ->assertOk()
            ->assertSee(route('app.events.cash', [$this->event, 'seksi' => $this->konsumsi->id]))
            ->assertSeeInOrder(['Buku kas', 'Persembahan khusus', 'Beli kertas HVS', 'Bayar katering gladi'])
            ->assertDontSee('href="'.route('events.finance', $this->event).'"', false);
    }

    public function test_seksi_saya_lists_the_open_tasks_of_that_division_only(): void
    {
        $this->makeTask($this->event, ['title' => 'Susun liturgi', 'division_id' => $this->acara->id, 'due_on' => '2026-11-29', 'owner_membership_id' => $this->membershipOf($this->worker, $this->event)->id]);
        $this->makeTask($this->event, ['title' => 'Pesan nasi kotak', 'division_id' => $this->konsumsi->id]);

        $this->actingAs($this->worker)->get(route('app.events.division', [$this->event, $this->acara]))
            ->assertOk()
            ->assertSee('Susun liturgi')
            ->assertSee('Terlambat 2 hari')
            ->assertSee('Priskila Acara')
            ->assertDontSee('Pesan nasi kotak');
    }

    public function test_seksi_saya_shows_the_latest_documentation_of_that_division(): void
    {
        $library = $this->app->make(AddLibraryItems::class);
        $library->link($this->event, 'https://example.com/gladi', 'Video gladi acara', $this->acara->id, $this->worker);
        $library->link($this->event, 'https://example.com/menu', 'Menu konsumsi', $this->konsumsi->id, $this->worker);

        $this->actingAs($this->worker)->get(route('app.events.division', [$this->event, $this->acara]))
            ->assertOk()
            ->assertSee('Video gladi acara')
            ->assertSee('https://example.com/gladi')
            ->assertDontSee('Menu konsumsi');
    }

    public function test_an_invited_member_sees_the_invitation_on_beranda(): void
    {
        $newcomer = User::factory()->create();
        $this->seat($newcomer, $this->event, CommitteeRoleKind::DivisionMember, $this->konsumsi, accepted: false);

        $this->actingAs($newcomer)->get(route('app.home'))
            ->assertOk()
            ->assertSee('Undangan panitia')
            ->assertSee(route('events.invitation.respond', [$this->event, 'accept']))
            ->assertDontSee('Anda belum menjadi panitia aktif');
    }

    public function test_everyone_reads_the_meeting_results_and_nobody_enters_them_in_the_app(): void
    {
        $meeting = $this->app->make(SaveMeeting::class)->handle($this->event, new Meeting, [
            'title' => 'Rapat pleno 2', 'meets_on' => '2026-11-30', 'starts_at' => '19:00',
        ], $this->organizer);
        $this->app->make(SaveMinutes::class)->handle($meeting, '<p>Liturgi disetujui.</p><script>alert(1)</script>', ['Gladi bersih 23 Desember'], [
            ['title' => 'Kirim undangan gladi', 'owner_membership_id' => $this->membershipOf($this->worker, $this->event)->id, 'due_on' => '2026-12-05'],
        ], 0, $this->organizer);

        foreach ([$this->secretary, $this->worker] as $person) {
            $this->actingAs($person)->get(route('app.events.meeting', [$this->event, $meeting]))
                ->assertOk()
                ->assertSee('<p>Liturgi disetujui.</p>', false)
                ->assertDontSee('<script>alert(1)</script>', false)
                ->assertSee('Gladi bersih 23 Desember')
                ->assertSee('Kirim undangan gladi')
                ->assertDontSee(route('events.meetings.attendance', [$this->event, $meeting]))
                ->assertDontSee(route('events.meetings.minutes', [$this->event, $meeting]));
        }

        $this->actingAs($this->secretary)->get(route('app.home'))->assertDontSee('Tulis notulen');
    }

    public function test_a_phone_gets_the_login_screen_of_the_app(): void
    {
        $this->withHeader('User-Agent', self::PHONE)->get(route('login'))
            ->assertOk()
            ->assertSee('app-auth-form', false)
            ->assertSee('Anda tetap masuk di HP ini selama 30 hari.')
            ->assertSee('name="remember" value="1"', false);

        $this->withHeader('User-Agent', self::LAPTOP)->get(route('login'))
            ->assertOk()
            ->assertDontSee('app-auth-form', false);
    }

    public function test_signing_out_of_and_back_into_the_app_stays_in_the_app_whatever_the_browser(): void
    {
        $this->withHeader('User-Agent', self::LAPTOP)->get(route('app.home'))->assertRedirect(route('login', ['app' => 1]));
        $this->withHeader('User-Agent', self::LAPTOP)->get(route('login', ['app' => 1]))->assertOk()->assertSee('app-auth-form', false)->assertSee('name="app" value="1"', false);

        $this->actingAs($this->worker)->post(route('logout'), ['app' => 1])->assertRedirect(route('login', ['app' => 1]));
        $this->assertGuest();

        $this->worker->forceFill(['username' => 'priskila', 'password' => Hash::make('Rahasia-2026!')])->save();
        $this->withHeader('User-Agent', self::LAPTOP)->post(route('login'), ['username' => 'priskila', 'password' => 'Rahasia-2026!', 'app' => 1])
            ->assertRedirect(route('app.home'));
    }

    public function test_a_sign_in_from_the_app_lasts_30_days_and_a_desktop_sign_in_keeps_the_default(): void
    {
        $this->travelTo('2026-12-01 08:00:00');
        $this->worker->forceFill(['username' => 'priskila', 'password' => Hash::make('Rahasia-2026!')])->save();
        $recaller = Auth::guard('web')->getRecallerName();
        $credentials = ['username' => 'priskila', 'password' => 'Rahasia-2026!', 'remember' => 1];

        $phone = $this->withHeader('User-Agent', self::PHONE)->post(route('login'), $credentials);
        $this->assertSame(now()->addDays(30)->getTimestamp(), $phone->getCookie($recaller, false)->getExpiresTime());
        $this->post(route('logout'));
        $this->flushHeaders();

        $app = $this->withHeader('User-Agent', self::LAPTOP)->post(route('login'), [...$credentials, 'app' => 1]);
        $this->assertSame(now()->addDays(30)->getTimestamp(), $app->getCookie($recaller, false)->getExpiresTime());
        $this->post(route('logout'));

        $desktop = $this->withHeader('User-Agent', self::LAPTOP)->post(route('login'), $credentials);
        $this->assertGreaterThan(now()->addYear()->getTimestamp(), $desktop->getCookie($recaller, false)->getExpiresTime());
    }

    public function test_a_notice_about_a_task_opens_the_task_in_the_app(): void
    {
        $task = $this->makeTask($this->event, ['title' => 'Cetak liturgi', 'division_id' => $this->acara->id, 'owner_membership_id' => $this->membershipOf($this->worker, $this->event)->id]);
        $notice = $this->worker->notifications()->firstOrFail();

        $this->actingAs($this->worker)->get(route('app.notifications'))->assertOk()->assertSee('Cetak liturgi');
        $this->actingAs($this->worker)->get(route('app.notifications.open', $notice->id))
            ->assertRedirect(route('app.events.task', [$this->event, $task]));

        $this->assertNotNull($notice->fresh()->read_at);
        $this->actingAs($this->worker)->get(route('app.events.task', [$this->event, $task]))
            ->assertOk()
            ->assertSee(route('events.tasks.complete', [$this->event, $task]));
    }

    public function test_tugas_tim_lists_the_open_work_of_every_division_with_its_comments(): void
    {
        $treasurerMembership = $this->membershipOf($this->treasurer, $this->event);
        $menu = $this->makeTask($this->event, ['title' => 'Pesan nasi kotak', 'division_id' => $this->konsumsi->id, 'due_on' => '2026-12-02']);
        $this->makeTask($this->event, ['title' => 'Susun RAB', 'owner_membership_id' => $treasurerMembership->id, 'due_on' => '2026-12-10']);
        $done = $this->makeTask($this->event, ['title' => 'Sewa kursi', 'division_id' => $this->konsumsi->id]);
        $this->app->make(CompleteTask::class)->handle($done, 'Beres.', [], $this->organizer);
        $this->app->make(PostTaskComment::class)->handle($menu, $this->treasurer, 'Menunya sudah final?');

        $this->actingAs($this->worker)->get(route('app.tasks', ['tab' => 'tim']))
            ->assertOk()
            ->assertSeeInOrder(['Pesan nasi kotak', 'Seksi Konsumsi', 'Susun RAB', 'Debora Bendahara', 'Pengurus Inti'])
            ->assertSee('data-team-filter', false)
            ->assertSee(route('app.events.task', [$this->event, $menu]))
            ->assertDontSee('Sewa kursi');

        $this->actingAs($this->worker)->get(route('app.tasks'))->assertDontSee('Pesan nasi kotak');
    }

    public function test_in_the_app_the_core_team_finishes_anyones_task_and_a_division_only_its_own(): void
    {
        $coordinator = User::factory()->create(['name' => 'Yosua Koordinator']);
        $this->seat($coordinator, $this->event, CommitteeRoleKind::DivisionCoordinator, $this->acara);
        $workers = $this->makeTask($this->event, ['title' => 'Susun liturgi', 'division_id' => $this->acara->id, 'owner_membership_id' => $this->membershipOf($this->worker, $this->event)->id]);
        $shared = $this->makeTask($this->event, [
            'title' => 'Latihan paduan suara', 'division_id' => $this->acara->id, 'owner_membership_id' => $this->membershipOf($coordinator, $this->event)->id,
        ], [$this->membershipOf($this->worker, $this->event)]);
        $finishWorkers = route('events.tasks.complete', [$this->event, $workers]);
        $finishShared = route('events.tasks.complete', [$this->event, $shared]);

        foreach ([$this->secretary, $this->treasurer] as $core) {
            $this->actingAs($core)->get(route('app.events.task', [$this->event, $workers]))->assertOk()->assertSee($finishWorkers);
            $this->actingAs($core)->get(route('app.tasks', ['tab' => 'tim']))->assertOk()->assertSee($finishWorkers);
        }

        $this->actingAs($coordinator)->get(route('app.events.task', [$this->event, $workers]))->assertOk()->assertSee('Susun liturgi')->assertDontSee($finishWorkers);
        $this->actingAs($coordinator)->get(route('app.tasks', ['tab' => 'tim']))->assertOk()->assertSee('Susun liturgi')->assertDontSee($finishWorkers);

        $this->actingAs($coordinator)->get(route('app.events.division', [$this->event, $this->acara]))
            ->assertDontSee($finishWorkers)
            ->assertSee($finishShared);

        $this->actingAs($this->worker)->get(route('app.tasks', ['tab' => 'tim']))
            ->assertSee($finishWorkers)
            ->assertSee($finishShared);
    }

    public function test_anyone_in_the_committee_comments_on_someone_elses_task_and_sees_new_comments_arrive(): void
    {
        $helper = User::factory()->create(['name' => 'Lukas Konsumsi']);
        $this->seat($helper, $this->event, CommitteeRoleKind::DivisionMember, $this->konsumsi);
        $task = $this->makeTask($this->event, ['title' => 'Cetak liturgi', 'division_id' => $this->acara->id, 'owner_membership_id' => $this->membershipOf($this->worker, $this->event)->id]);
        $first = $this->app->make(PostTaskComment::class)->handle($task, $this->worker, 'Draf sudah di grup.');

        $this->actingAs($helper)->get(route('app.events.task', [$this->event, $task]))
            ->assertOk()
            ->assertSee('Draf sudah di grup.')
            ->assertSee(route('events.tasks.comments.insert', [$this->event, $task]))
            ->assertDontSee(route('events.tasks.comments.delete', [$this->event, $task, $first]));

        $reply = $this->app->make(PostTaskComment::class)->handle($task, $helper, "Siap, saya cek <b>malam</b> ini.\nTerima kasih.");

        $this->actingAs($helper)->getJson(route('app.events.task.comments', [$this->event, $task, 'after' => $first->id]))
            ->assertOk()
            ->assertJsonPath('data.ids', [$first->id, $reply->id])
            ->assertJsonCount(1, 'data.comments')
            ->assertJsonPath('data.comments.0.body', "Siap, saya cek <b>malam</b> ini.\nTerima kasih.")
            ->assertJsonPath('data.comments.0.is_mine', true)
            ->assertJsonPath('data.comments.0.delete_url', route('events.tasks.comments.delete', [$this->event, $task, $reply]));

        $notice = $this->worker->notifications()->where('type', 'task.commented')->firstOrFail();
        $this->actingAs($this->worker)->get(route('app.notifications.open', $notice->id))
            ->assertRedirect(route('app.events.task', [$this->event, $task]).'#komentar');
    }

    public function test_the_app_switches_only_to_events_where_the_person_serves(): void
    {
        $paskah = $this->makeEvent(['name' => 'Paskah 2027', 'starts_on' => '2027-03-28', 'ends_on' => '2027-03-28']);
        $this->seat($this->worker, $paskah, CommitteeRoleKind::DivisionMember, $this->makeDivision($paskah, 'Seksi Acara Paskah'));
        $elsewhere = $this->makeEvent(['name' => 'Retret Pemuda', 'starts_on' => '2027-02-10', 'ends_on' => '2027-02-12']);

        $this->actingAs($this->worker)->get(route('app.home'))->assertSee('Perayaan Natal 2026')->assertSee('Paskah 2027')->assertDontSee('Retret Pemuda');

        $this->actingAs($this->worker)->post(route('app.choose_event', $paskah))->assertRedirect(route('app.home'));
        $this->assertSame($paskah->id, session(AppWorkspace::SESSION_KEY));

        $this->actingAs($this->worker)->post(route('app.choose_event', $elsewhere))->assertNotFound();
        $this->assertSame($paskah->id, session(AppWorkspace::SESSION_KEY));
    }

    public function test_the_installed_app_starts_in_the_app(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertSame(['standalone', './app'], [$manifest['display'], $manifest['start_url']]);
        $this->actingAs($this->worker)->get(route('app.home'))
            ->assertSee('rel="manifest"', false)
            ->assertSee('assets/js/organizer/pwa.js', false)
            ->assertSee('data-install-banner', false);
    }
}
