<?php

namespace Tests\Feature;

use App\Enums\CommitteeRoleKind;
use App\Models\Division;
use App\Models\DocumentVersion;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCommittees;
use Tests\Concerns\BuildsWork;
use Tests\TestCase;

/**
 * Uploads stay small: photos are compressed before they are stored (longest side 1920 px,
 * quality 80%), documents may be at most 5 MB. The same everywhere files are uploaded.
 */
class UploadTest extends TestCase
{
    use BuildsCommittees;
    use BuildsWork;
    use LazilyRefreshDatabase;

    private Event $event;

    private Division $acara;

    private User $treasurer;

    private User $worker;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->setUpCommittees();
        $this->event = $this->makeEvent();
        $this->acara = $this->makeDivision($this->event, 'Seksi Acara');
        $this->treasurer = User::factory()->create();
        $this->seat($this->treasurer, $this->event, CommitteeRoleKind::Treasurer);
        $this->worker = User::factory()->create();
        $this->seat($this->worker, $this->event, CommitteeRoleKind::DivisionMember, $this->acara);
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    private function share(array $files)
    {
        return $this->actingAs($this->worker)->post(route('events.library.insert', $this->event), [
            'kind' => 'file', 'title' => 'Dokumentasi gladi', 'division_id' => $this->acara->id, 'files' => $files,
        ], ['Accept' => 'application/json']);
    }

    private function latestVersion(): DocumentVersion
    {
        return DocumentVersion::query()->latest('id')->firstOrFail();
    }

    public function test_a_large_photo_is_stored_smaller_and_upright_in_size(): void
    {
        $photo = UploadedFile::fake()->image('gladi.jpg', 4000, 3000);

        $this->share([$photo])->assertCreated();

        $version = $this->latestVersion();
        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($version->path));
        $this->assertSame([1920, 1440], [$width, $height]);
        $this->assertSame('image/jpeg', $version->mime_type);
        $this->assertLessThan($photo->getSize(), $version->size_bytes);
        $this->assertSame($version->size_bytes, Storage::disk('local')->size($version->path));
        $this->assertSame(hash('sha256', Storage::disk('local')->get($version->path)), $version->sha256);
    }

    public function test_a_png_screenshot_becomes_webp_and_keeps_its_name(): void
    {
        $this->share([UploadedFile::fake()->image('denah.png', 2400, 1600)])->assertCreated();

        $version = $this->latestVersion();
        $this->assertSame(['image/webp', 'denah.webp'], [$version->mime_type, $version->original_name]);
        $this->assertStringEndsWith('.webp', $version->path);
    }

    public function test_a_document_is_stored_as_it_is(): void
    {
        $this->share([UploadedFile::fake()->create('rundown.pdf', 300, 'application/pdf')])->assertCreated();

        $version = $this->latestVersion();
        $this->assertSame(['application/pdf', 'rundown.pdf', 300 * 1024], [$version->mime_type, $version->original_name, $version->size_bytes]);
    }

    public function test_documents_may_be_at_most_5_mb_and_photos_at_most_10_mb_before_compression(): void
    {
        $this->share([UploadedFile::fake()->create('proposal.pdf', 5 * 1024 + 1, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['files.0' => ['Dokumen "proposal.pdf" lebih dari 5 MB. Kecilkan dulu atau bagi menjadi beberapa file.']]);

        $this->share([UploadedFile::fake()->image('panggung.jpg', 800, 600)->size(10 * 1024 + 1)])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['files.0' => ['Foto "panggung.jpg" lebih dari 10 MB.']]);

        $this->share([UploadedFile::fake()->image('panggung.jpg', 800, 600)->size(8 * 1024)])->assertCreated();
        $this->share([UploadedFile::fake()->create('rab.pdf', 5 * 1024, 'application/pdf')])->assertCreated();
    }

    public function test_task_evidence_and_receipts_follow_the_same_document_limit(): void
    {
        $task = $this->makeTask($this->event, ['division_id' => $this->acara->id, 'owner_membership_id' => $this->membershipOf($this->worker, $this->event)->id]);
        $tooLarge = fn () => UploadedFile::fake()->create('laporan.pdf', 6 * 1024, 'application/pdf');

        $this->actingAs($this->worker)->post(route('events.tasks.complete', [$this->event, $task]), [
            'result' => 'Beres.', 'files' => [$tooLarge()],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('files.0');

        $this->actingAs($this->treasurer)->post(route('events.finance.transactions.insert', $this->event), [
            'kind' => 'expense', 'occurred_on' => '2026-11-20', 'description' => 'Sewa sound system', 'amount' => '1500000', 'files' => [$tooLarge()],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('files.0');

        $this->assertSame(0, DocumentVersion::query()->count());
    }
}
