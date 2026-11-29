<?php

namespace Tests\Feature;

use App\Actions\Closeout\SaveDivisionReport;
use App\Actions\Closeout\SaveEventReport;
use App\Actions\Closeout\SaveSessionReport;
use App\Actions\Events\ChangeEventPhase;
use App\Enums\CommitteeRoleKind;
use App\Enums\EventPhase;
use App\Enums\EventStatus;
use App\Models\Division;
use App\Models\DivisionReport;
use App\Models\Event;
use App\Models\EventReport;
use App\Models\EventSession;
use App\Models\SessionReport;
use App\Models\User;
use App\Services\LpjPdf;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCommittees;
use Tests\TestCase;
use ZipArchive;

/**
 * Closing an event: laporan seksi (web and phone) from the evaluation phase on, the laporan umum
 * and laporan acara by the core team, the Penutupan tab and the LPJ (PDF and Word).
 */
class CloseoutTest extends TestCase
{
    use BuildsCommittees;
    use LazilyRefreshDatabase;

    private Event $event;

    private Division $acara;

    private Division $konsumsi;

    private User $chair;

    private User $secretary;

    private User $supervisor;

    private User $worker;

    private User $caterer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo('2026-12-28 03:00:00');
        $this->setUpCommittees();
        $this->event = $this->makeEvent();
        $this->acara = $this->makeDivision($this->event, 'Seksi Acara');
        $this->konsumsi = $this->makeDivision($this->event, 'Seksi Konsumsi');
        foreach (['chair' => CommitteeRoleKind::Chair, 'secretary' => CommitteeRoleKind::Secretary, 'supervisor' => CommitteeRoleKind::Supervisor] as $property => $kind) {
            $this->{$property} = User::factory()->create(['name' => $kind->label().' Natal']);
            $this->seat($this->{$property}, $this->event, $kind);
        }
        $this->worker = User::factory()->create(['name' => 'Priskila']);
        $this->seat($this->worker, $this->event, CommitteeRoleKind::DivisionMember, $this->makeDivision($this->event, 'Sub-seksi Musik', $this->acara));
        $this->caterer = User::factory()->create(['name' => 'Lukas']);
        $this->seat($this->caterer, $this->event, CommitteeRoleKind::DivisionMember, $this->konsumsi);
    }

    private function evaluate(): void
    {
        $this->app->make(ChangeEventPhase::class)->handle($this->event, EventPhase::Evaluation, null, $this->organizer);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(User $actor, Division $division, array $data = [])
    {
        return $this->actingAs($actor)->post(route('events.reports.save', [$this->event, $division]), [
            'summary' => 'Liturgi dicetak 800 eksemplar.',
            ...$data,
        ], ['Accept' => 'application/json']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveSession(User $actor, EventSession $session, array $data = [])
    {
        return $this->actingAs($actor)->post(route('events.reports.session.save', [$this->event, $session]), [
            'attendance' => '1.250',
            'summary' => 'Ibadah dimulai tepat waktu.',
            ...$data,
        ], ['Accept' => 'application/json']);
    }

    public function test_the_core_team_writes_the_laporan_umum_and_a_laporan_per_acara_from_the_evaluation_phase(): void
    {
        $ibadah = $this->event->sessions()->sole();
        $this->saveSession($this->chair, $ibadah)->assertForbidden();

        $this->evaluate();

        $this->saveSession($this->worker, $ibadah)->assertForbidden();
        $this->actingAs($this->worker)->post(route('events.reports.event.save', $this->event), ['summary' => 'Ringkas.'], ['Accept' => 'application/json'])->assertForbidden();
        $this->saveSession($this->chair, $ibadah, ['summary' => ''])->assertUnprocessable()->assertJsonValidationErrors('summary');

        $this->saveSession($this->chair, $ibadah, ['notes' => 'Proyektor sempat mati.', 'files' => [UploadedFile::fake()->image('ibadah.jpg')]])->assertCreated();
        $this->saveSession($this->secretary, $ibadah, ['summary' => 'Ibadah dimulai pukul 18.05.'])->assertOk();
        $report = SessionReport::query()->sole();
        $this->assertSame([$ibadah->id, 1250, 'Ibadah dimulai pukul 18.05.', null], [$report->event_session_id, $report->attendance, $report->summary, $report->notes]);
        $photo = $report->photos()->sole();
        $this->actingAs($this->caterer)->get(route('events.reports.session.photo', [$this->event, $ibadah, $photo->id]))->assertOk();
        $this->actingAs($this->caterer)->post(route('events.reports.session.photo.delete', [$this->event, $ibadah, $photo->id]), [], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($this->chair)->post(route('events.reports.session.photo.delete', [$this->event, $ibadah, $photo->id]), [], ['Accept' => 'application/json'])->assertOk();
        $this->assertSoftDeleted($photo);

        $this->actingAs($this->chair)->post(route('events.reports.event.save', $this->event), [
            'summary' => 'Natal dirayakan bersama 1.250 jemaat.',
            'achievements' => 'Target kehadiran tercapai.',
            'obstacles' => '',
        ], ['Accept' => 'application/json'])->assertCreated();
        $global = EventReport::query()->sole();
        $this->assertSame(['Natal dirayakan bersama 1.250 jemaat.', 'Target kehadiran tercapai.', null], [$global->summary, $global->achievements, $global->obstacles]);

        $this->actingAs($this->worker)->get(route('events.closeout', $this->event))
            ->assertOk()
            ->assertSee('Natal dirayakan bersama 1.250 jemaat.')
            ->assertSee('Ibadah dimulai pukul 18.05.')
            ->assertDontSee(route('events.reports.session.save', [$this->event, $ibadah]));
    }

    public function test_the_phone_gives_the_core_team_laporan_kegiatan_to_write_and_the_others_only_to_read(): void
    {
        $ibadah = $this->event->sessions()->sole();
        $this->actingAs($this->chair)->get(route('app.home'))->assertDontSee(route('app.events.closeout', $this->event));

        $this->evaluate();

        $this->actingAs($this->chair)->get(route('app.home'))->assertSee(route('app.events.closeout', $this->event))->assertSee('Laporan umum belum · 0/1 acara');
        $this->actingAs($this->chair)->get(route('app.events.closeout', $this->event))
            ->assertOk()
            ->assertSee(route('events.reports.event.save', $this->event))
            ->assertSee(route('events.reports.session.save', [$this->event, $ibadah]))
            ->assertSee('Tambah foto acara');

        $this->actingAs($this->worker)->get(route('app.home'))->assertDontSee(route('app.events.closeout', $this->event));
        $this->actingAs($this->worker)->get(route('app.events.closeout', $this->event))
            ->assertOk()
            ->assertDontSee(route('events.reports.session.save', [$this->event, $ibadah]));
    }

    public function test_the_penutupan_tab_and_reports_exist_only_from_the_evaluation_phase(): void
    {
        $this->actingAs($this->worker)->get(route('events.overview', $this->event))->assertDontSee(route('events.closeout', $this->event));
        $this->actingAs($this->worker)->get(route('events.closeout', $this->event))->assertForbidden();
        $this->save($this->worker, $this->acara)->assertForbidden();
        $this->actingAs($this->worker)->get(route('app.events.division', [$this->event, $this->acara]))->assertDontSee('id="laporan"', false);

        $this->evaluate();

        $this->actingAs($this->worker)->get(route('events.overview', $this->event))->assertSee(route('events.closeout', $this->event));
        $this->actingAs($this->worker)->get(route('events.closeout', $this->event))->assertOk()->assertSee('Laporan Seksi')->assertSee('Belum ditulis');
        $this->actingAs($this->worker)->get(route('app.home'))->assertSee('Laporan Seksi Acara');
    }

    public function test_a_division_writes_its_own_report_with_photos_and_a_sub_division_writes_in_its_parents(): void
    {
        $this->evaluate();

        $this->save($this->worker, $this->acara, [
            'obstacles' => 'Printer sempat rusak.',
            'recommendations' => 'Cetak seminggu lebih awal.',
            'files' => [UploadedFile::fake()->image('gladi.jpg', 3000, 2000)],
        ])->assertCreated();

        $report = DivisionReport::query()->sole();
        $this->assertSame([$this->acara->id, 'Liturgi dicetak 800 eksemplar.', 'Printer sempat rusak.', 'Cetak seminggu lebih awal.'], [$report->division_id, $report->summary, $report->obstacles, $report->recommendations]);
        $photo = $report->photos()->sole();
        $this->assertSame([1920, 1280], array_slice(getimagesizefromstring(Storage::disk('local')->get($photo->latestVersion->path)), 0, 2));

        $this->save($this->worker, $this->acara, ['summary' => 'Liturgi dicetak 800 eksemplar, sisa 20.'])->assertOk();
        $this->assertSame(1, DivisionReport::query()->count());
        $this->assertSame('Liturgi dicetak 800 eksemplar, sisa 20.', $report->fresh()->summary);

        $this->actingAs($this->caterer)->get(route('events.reports.photo', [$this->event, $this->acara, $photo->id]))->assertOk();
        $this->actingAs($this->caterer)->post(route('events.reports.photo.delete', [$this->event, $this->acara, $photo->id]), [], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($this->worker)->post(route('events.reports.photo.delete', [$this->event, $this->acara, $photo->id]), [], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(0, $report->photos()->count());
        $this->assertSoftDeleted($photo);
    }

    public function test_only_the_division_and_the_core_team_write_a_report_and_nothing_changes_once_the_event_is_completed(): void
    {
        $this->evaluate();

        $this->save($this->caterer, $this->acara)->assertForbidden();
        $this->save($this->supervisor, $this->acara)->assertForbidden();
        $this->save($this->secretary, $this->acara)->assertCreated();
        $this->save($this->worker, $this->acara, ['summary' => ''])->assertUnprocessable()->assertJsonPath('errors.summary.0', 'Tuliskan apa saja yang sudah dikerjakan seksi ini.');

        $this->event->forceFill(['status' => EventStatus::Completed])->save();

        $this->save($this->worker, $this->acara)->assertForbidden();
        $this->actingAs($this->worker)->get(route('events.closeout', $this->event))->assertOk()->assertSee('Event sudah ditutup')->assertDontSee('data-report-edit', false);
    }

    public function test_the_phone_shows_the_report_on_seksi_saya_for_the_parent_division(): void
    {
        $this->evaluate();
        $musik = $this->event->divisions()->where('name', 'Sub-seksi Musik')->sole();

        $this->actingAs($this->worker)->get(route('app.events.division', [$this->event, $musik]))
            ->assertOk()
            ->assertSee('Laporan Seksi Acara')
            ->assertSee(route('events.reports.save', [$this->event, $this->acara]))
            ->assertSee('Tambah foto kegiatan');
        $this->actingAs($this->worker)->get(route('app.home'))->assertSee('Hasil, kendala, dan saran seksi');
    }

    public function test_the_lpj_brings_together_the_committee_the_reports_the_money_and_the_evaluation(): void
    {
        $this->evaluate();
        $this->app->make(SaveDivisionReport::class)->handle($this->event, $this->acara, [
            'summary' => 'Ibadah berjalan khidmat.', 'obstacles' => null, 'recommendations' => 'Latihan paduan suara lebih awal.',
        ], [UploadedFile::fake()->image('ibadah.jpg', 1200, 800)], $this->worker);

        $this->app->make(SaveSessionReport::class)->handle($this->event, $this->event->sessions()->sole(), [
            'attendance' => 1250, 'summary' => 'Jemaat memenuhi gedung.', 'notes' => null,
        ], [UploadedFile::fake()->image('jemaat.png', 800, 600)], $this->chair);
        $this->app->make(SaveEventReport::class)->handle($this->event, [
            'summary' => 'Natal dirayakan & disyukuri bersama.', 'achievements' => null, 'obstacles' => null, 'recommendations' => 'Mulai persiapan sejak Oktober.',
        ], $this->chair);

        $html = $this->app->make(LpjPdf::class)->html($this->chair, $this->event);
        $this->assertStringContainsString('Hasil Kegiatan', $html);
        $this->assertStringContainsString('Natal dirayakan &amp; disyukuri bersama.', $html);
        $this->assertStringContainsString('1.250 orang', $html);
        $this->assertStringContainsString('Jemaat memenuhi gedung.', $html);
        $this->assertStringContainsString('Mulai persiapan sejak Oktober.', $html);
        $this->assertStringContainsString('Laporan Pertanggungjawaban', $html);
        $this->assertStringContainsString('Ketua Natal', $html);
        $this->assertStringContainsString('Ibadah berjalan khidmat.', $html);
        $this->assertStringContainsString('data:image/jpeg;base64,', $html);
        $this->assertStringContainsString('Seksi Konsumsi', $html);
        $this->assertStringContainsString('Laporan belum ditulis.', $html);
        $this->assertStringContainsString('Latihan paduan suara lebih awal.', $html);

        $response = $this->actingAs($this->worker)->get(route('events.closeout.lpj', $this->event))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="lpj-perayaan-natal-2026.pdf"');
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $response = $this->actingAs($this->worker)->get(route('events.closeout.lpj.docx', $this->event))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->assertDownload('lpj-perayaan-natal-2026.docx');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->getFile()->getPathname()));
        $document = $zip->getFromName('word/document.xml');
        $images = collect(range(0, $zip->numFiles - 1))->filter(fn (int $index): bool => str_starts_with($zip->getNameIndex($index), 'word/media/'))->count();
        $zip->close();
        $this->assertStringContainsString('Laporan Pertanggungjawaban', $document);
        $this->assertStringContainsString('Natal dirayakan &amp; disyukuri bersama.', $document);
        $this->assertStringContainsString('Jemaat memenuhi gedung.', $document);
        $this->assertStringContainsString('Ibadah berjalan khidmat.', $document);
        $this->assertSame(2, $images);
    }
}
