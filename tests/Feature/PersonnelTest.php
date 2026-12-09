<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PersonnelTest extends TestCase
{
    use RefreshDatabase;

    private function person(array $overrides = []): array
    {
        return array_merge([
            'service_number' => 'O-12345',
            'rank' => 'LT',
            'last_name' => 'Dela Cruz',
            'first_name' => 'Juan',
            'unit' => 'CG District NCR-CL',
            'status' => 'active',
        ], $overrides);
    }

    public function test_officer_creates_personnel_with_square_photo(): void
    {
        Storage::fake('local');
        $officer = User::factory()->create(['role' => 'id_officer']);

        $response = $this->actingAs($officer)->post('/personnel', $this->person([
            'photo' => UploadedFile::fake()->image('portrait.jpg', 800, 1000),
            'consent' => '1',
        ]));

        $person = Personnel::where('service_number', 'O-12345')->firstOrFail();
        $response->assertRedirect("/personnel/{$person->id}");

        Storage::disk('local')->assertExists($person->photo_path);
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($person->photo_path));
        $this->assertSame([600, 600], [$w, $h]);
        $this->assertNotNull($person->consent_at);

        $this->actingAs($officer)->get("/personnel/{$person->id}/photo")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'created', 'subject_id' => $person->id, 'user_id' => $officer->id]);
    }

    public function test_replacing_photo_deletes_old_file_and_audits_change(): void
    {
        Storage::fake('local');
        $officer = User::factory()->create(['role' => 'id_officer']);
        $this->actingAs($officer)->post('/personnel', $this->person(['photo' => UploadedFile::fake()->image('a.jpg', 700, 700)]));
        $person = Personnel::firstOrFail();
        $oldPath = $person->photo_path;

        $this->actingAs($officer)->put("/personnel/{$person->id}", $this->person([
            'rank' => 'LCDR',
            'photo' => UploadedFile::fake()->image('b.png', 900, 600),
        ]))->assertRedirect();

        $person->refresh();
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($person->photo_path);

        $log = AuditLog::where('action', 'updated')->latest('id')->firstOrFail();
        $this->assertSame(['from' => 'LT', 'to' => 'LCDR'], $log->changes['rank']);
    }

    public function test_duplicate_service_number_is_rejected(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $this->actingAs($officer)->post('/personnel', $this->person());

        $this->actingAs($officer)->post('/personnel', $this->person(['first_name' => 'Pedro']))
            ->assertSessionHasErrors('service_number');
        $this->assertSame(1, Personnel::count());
    }

    public function test_viewer_can_view_but_not_edit_or_delete(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $person = Personnel::create($this->person());

        $this->actingAs($viewer)->get('/personnel')->assertOk()->assertSee('Dela Cruz');
        $this->actingAs($viewer)->get("/personnel/{$person->id}")->assertOk();
        $this->actingAs($viewer)->get('/personnel/create')->assertForbidden();
        $this->actingAs($viewer)->post('/personnel', $this->person(['service_number' => 'X']))->assertForbidden();
        $this->actingAs($viewer)->delete("/personnel/{$person->id}")->assertForbidden();
    }

    public function test_admin_delete_is_soft(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $person = Personnel::create($this->person());

        $this->actingAs($admin)->delete("/personnel/{$person->id}")->assertRedirect('/personnel');

        $this->assertSoftDeleted($person);
        $this->assertDatabaseHas('audit_logs', ['action' => 'deleted', 'subject_id' => $person->id]);
    }

    public function test_search_filters_by_name_and_service_number(): void
    {
        $viewer = User::factory()->create();
        Personnel::create($this->person());
        Personnel::create($this->person(['service_number' => 'E-777', 'last_name' => 'Santos', 'first_name' => 'Maria']));

        $this->actingAs($viewer)->get('/personnel?q=Santos')->assertSee('E-777')->assertDontSee('O-12345');
        $this->actingAs($viewer)->get('/personnel?q=O-123')->assertSee('Dela Cruz')->assertDontSee('Santos');
    }

    public function test_csv_import_saves_all_rows_including_windows_1252_names(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $csv = "\u{FEFF}Service_Number,rank,last_name,first_name,unit\r\n"
            ."E-1,PO1,Santos,Maria,CGS Manila\r\n"
            .mb_convert_encoding("E-2,SN1,Peña,Jose,CGS Manila\r\n", 'Windows-1252', 'UTF-8')
            .",,,,\r\n";

        $this->actingAs($officer)->post('/personnel/import', [
            'file' => UploadedFile::fake()->createWithContent('people.csv', $csv),
        ])->assertRedirect('/personnel')->assertSessionHas('status', '2 personnel records imported.');

        $this->assertSame('Peña', Personnel::where('service_number', 'E-2')->value('last_name'));
    }

    public function test_csv_import_with_bad_row_saves_nothing(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        Personnel::create($this->person(['service_number' => 'E-9']));
        $csv = "service_number,rank,last_name,first_name,unit\n"
            ."E-1,PO1,Santos,Maria,CGS Manila\n"
            ."E-2,SN1,,Jose,CGS Manila\n"   // missing last name
            ."E-1,SN2,Reyes,Ana,CGS Manila\n" // repeated in file
            ."E-9,SN2,Lim,Ben,CGS Manila\n";  // already in database

        $this->actingAs($officer)->post('/personnel/import', [
            'file' => UploadedFile::fake()->createWithContent('people.csv', $csv),
        ])->assertSessionHasErrors('file');

        $rowErrors = session('rowErrors');
        $this->assertCount(3, $rowErrors);
        $this->assertStringStartsWith('Row 3:', $rowErrors[0]);
        $this->assertStringStartsWith('Row 4:', $rowErrors[1]);
        $this->assertStringStartsWith('Row 5:', $rowErrors[2]);
        $this->assertSame(1, Personnel::count());
    }

    public function test_csv_import_rejects_missing_columns(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);

        $this->actingAs($officer)->post('/personnel/import', [
            'file' => UploadedFile::fake()->createWithContent('people.csv', "name,unit\nJuan,CGS\n"),
        ])->assertSessionHasErrors('file');

        $this->assertSame(0, Personnel::count());
    }
}
