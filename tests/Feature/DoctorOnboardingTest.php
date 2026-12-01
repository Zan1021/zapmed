<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Admin\DoctorApplications;
use App\Livewire\DoctorApply;
use App\Models\DoctorApplication;
use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DoctorOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin]);
    }

    private function application(array $overrides = []): DoctorApplication
    {
        return DoctorApplication::create(array_merge([
            'first_name' => 'Thandi',
            'last_name' => 'Mokoena',
            'email' => 'thandi@example.com',
            'phone' => '0821234567',
            'hpcsa_number' => 'MP0998877',
            'speciality' => 'General Practitioner',
            'qualification' => 'MBChB',
            'years_experience' => 5,
            'doctor_type' => 'full_time',
            'hpcsa_certificate_path' => 'doctor-applications/certificates/cert.png',
            'id_document_path' => 'doctor-applications/id-documents/id.png',
        ], $overrides));
    }

    public function test_applicant_documents_are_stored_privately(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        Livewire::test(DoctorApply::class)
            ->set('first_name', 'Thandi')->set('last_name', 'Mokoena')
            ->set('email', 'thandi@example.com')->set('phone', '0821234567')
            ->set('hpcsa_number', 'MP0998877')->set('qualification', 'MBChB')
            ->set('hpcsa_certificate', UploadedFile::fake()->image('cert.png'))
            ->set('id_document', UploadedFile::fake()->image('id.png'))
            ->set('agree_terms', true)
            ->call('submit')
            ->assertHasNoErrors();

        $application = DoctorApplication::firstOrFail();
        Storage::disk('local')->assertExists($application->hpcsa_certificate_path);
        Storage::disk('local')->assertExists($application->id_document_path);
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_only_admins_can_open_applicant_documents(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('doctor-applications/id-documents/id.png', 'img');
        $application = $this->application();

        $url = route('admin.doctor-applications.document', [$application, 'id']);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => UserRole::Patient]))->get($url)->assertForbidden();
        $this->actingAs($this->admin())->get($url)->assertOk();
    }

    public function test_documents_not_yet_moved_off_the_public_disk_still_open_for_admins(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('doctor-applications/id-documents/id.png', 'img');
        $application = $this->application();

        $this->actingAs($this->admin())
            ->get(route('admin.doctor-applications.document', [$application, 'id']))
            ->assertOk();
    }

    public function test_secure_command_moves_public_files_to_private(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('doctor-applications/id-documents/id.png', 'img');
        Storage::disk('public')->put('doctor-applications/certificates/cert.png', 'cert');
        $this->application();

        $this->artisan('zapmed:secure-doctor-documents')->assertSuccessful();

        Storage::disk('public')->assertMissing('doctor-applications/id-documents/id.png');
        Storage::disk('local')->assertExists('doctor-applications/id-documents/id.png');
        Storage::disk('local')->assertExists('doctor-applications/certificates/cert.png');
    }

    public function test_approving_creates_doctor_who_must_change_password(): void
    {
        $application = $this->application();

        Livewire::actingAs($this->admin())->test(DoctorApplications::class)
            ->call('approve', $application->id);

        $user = User::where('email', 'thandi@example.com')->firstOrFail();
        $this->assertSame(UserRole::Doctor, $user->role);
        $this->assertTrue($user->must_change_password);
        $this->assertFalse($user->two_factor_enabled);
        $this->assertTrue(DoctorProfile::where('user_id', $user->id)->value('is_verified'));
        $this->assertSame('approved', $application->fresh()->status);
    }

    public function test_two_factor_is_switched_on_for_new_doctors_when_required(): void
    {
        config(['operations.staff.require_two_factor' => true]);
        $application = $this->application();

        Livewire::actingAs($this->admin())->test(DoctorApplications::class)
            ->call('approve', $application->id);

        $this->assertTrue(User::where('email', 'thandi@example.com')->firstOrFail()->two_factor_enabled);
    }

    public function test_approving_an_email_that_already_has_an_account_gives_a_clear_error(): void
    {
        User::factory()->create(['email' => 'Thandi@Example.com', 'role' => UserRole::Patient]);
        $application = $this->application();

        Livewire::actingAs($this->admin())->test(DoctorApplications::class)
            ->call('approve', $application->id)
            ->assertSee('already exists');

        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame(0, DoctorProfile::count());
    }

    public function test_an_application_cannot_be_approved_twice(): void
    {
        $application = $this->application();
        $component = Livewire::actingAs($this->admin())->test(DoctorApplications::class);

        $component->call('approve', $application->id)->call('approve', $application->id)
            ->assertSee('already been reviewed');

        $this->assertSame(1, User::where('email', 'thandi@example.com')->count());
    }

    public function test_doctor_with_temporary_password_is_sent_to_profile_until_it_is_changed(): void
    {
        $doctor = User::factory()->create(['role' => UserRole::Doctor, 'must_change_password' => true]);

        $this->actingAs($doctor)->get(route('doctor.patients'))->assertRedirect(route('profile'));
        $this->actingAs($doctor)->get(route('profile'))->assertOk()->assertSee('Please set your own password');

        $doctor->update(['must_change_password' => false]);

        $this->actingAs($doctor)->get(route('doctor.patients'))->assertOk();
    }

    public function test_changing_the_password_clears_the_requirement(): void
    {
        $doctor = User::factory()->create([
            'role' => UserRole::Doctor,
            'must_change_password' => true,
            'password' => bcrypt('temporary-pass-1'),
        ]);

        Livewire::actingAs($doctor)->test('profile.update-password-form')
            ->set('current_password', 'temporary-pass-1')
            ->set('password', 'A-New-Strong-Pass-9!')
            ->set('password_confirmation', 'A-New-Strong-Pass-9!')
            ->call('updatePassword')
            ->assertHasNoErrors();

        $this->assertFalse($doctor->fresh()->must_change_password);
    }
}
