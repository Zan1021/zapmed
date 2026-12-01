<?php

namespace App\Livewire\Admin;

use App\Models\DoctorApplication;
use App\Models\User;
use App\Models\DoctorProfile;
use App\Enums\UserRole;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\OutboundMessage;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class DoctorApplications extends Component
{
    use WithPagination;

    public string $statusFilter = 'pending';
    public ?int $viewingId = null;
    public string $adminNotes = '';

    public function filterByStatus(string $status)
    {
        $this->statusFilter = $status;
        $this->resetPage();
    }

    public function viewApplication(int $id)
    {
        $this->viewingId = $id;
        $app = DoctorApplication::find($id);
        $this->adminNotes = $app->admin_notes ?? '';
    }

    public function closeView()
    {
        $this->viewingId = null;
        $this->adminNotes = '';
    }

    public function approve(int $id)
    {
        $application = DoctorApplication::findOrFail($id);

        if (! $application->isPending()) {
            session()->flash('error', "Dr. {$application->name}'s application has already been reviewed.");
            $this->viewingId = null;

            return;
        }

        // An account with this email (even a deleted one) blocks the new doctor account.
        // Say so plainly instead of failing with a database error.
        $emailTaken = User::withTrashed()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($application->email)])
            ->exists();

        if ($emailTaken) {
            session()->flash('error', "Cannot approve: an account with the email {$application->email} already exists. "
                . 'Ask the applicant to apply with a different email, or change that account\'s role under Users.');
            $this->viewingId = null;

            return;
        }

        $password = Str::random(16);

        // Account, profile and application status are saved together or not at all.
        try {
            DB::transaction(function () use ($application, $password) {
                $user = User::create([
                    'first_name' => $application->first_name,
                    'last_name' => $application->last_name,
                    'email' => $application->email,
                    'phone' => $application->phone,
                    'role' => UserRole::Doctor,
                    'password' => Hash::make($password),
                    // The password is emailed, so the doctor must set their own at first login.
                    'must_change_password' => true,
                    'two_factor_enabled' => (bool) config('operations.staff.require_two_factor'),
                    'email_verified_at' => now(),
                ]);

                DoctorProfile::create([
                    'user_id' => $user->id,
                    'hpcsa_number' => $application->hpcsa_number,
                    'speciality' => $application->speciality,
                    'qualification' => $application->qualification,
                    'doctor_type' => $application->doctor_type,
                    'is_verified' => true,
                ]);

                $application->update([
                    'status' => 'approved',
                    'admin_notes' => $this->adminNotes,
                    'reviewed_at' => now(),
                    'reviewed_by' => auth()->id(),
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            session()->flash('error', "Cannot approve: this email or HPCSA number is already registered on another account.");
            $this->viewingId = null;

            return;
        }
        // Send approval email with temporary password
        try {
            app(NotificationDispatcher::class)->sendVia(new OutboundMessage(
                templateKey: 'doctor.application_approved',
                category: 'transactional',
                user: null,
                email: $application->email,
                subject: 'Welcome to Zapmed - Application Approved',
                body: "Dear Dr. {$application->first_name} {$application->last_name},\n\n" .
                    "Congratulations! Your application to join Zapmed has been approved.\n\n" .
                    "You can now log in with the following credentials:\n" .
                    "Email: {$application->email}\n" .
                    "Temporary Password: {$password}\n\n" .
                    "You will be asked to set your own password the first time you log in.\n\n" .
                    "After logging in, you'll be asked to set your availability schedule so patients can book consultations with you.\n\n" .
                    "Login here: " . url('/login') . "\n\n" .
                    "Welcome to the team!\n" .
                    "The Zapmed Team",
                meta: ['doctor_application_id' => $application->id],
            ), 'email');
        } catch (\Exception $e) {
            // Continue even if email fails
        }

        $this->viewingId = null;
        session()->flash('message', "Dr. {$application->name} approved and account created.");
    }

    public function reject(int $id)
    {
        $application = DoctorApplication::findOrFail($id);

        $application->update([
            'status' => 'rejected',
            'admin_notes' => $this->adminNotes,
            'reviewed_at' => now(),
            'reviewed_by' => auth()->id(),
        ]);

        // Send rejection email
        try {
            app(NotificationDispatcher::class)->sendVia(new OutboundMessage(
                templateKey: 'doctor.application_rejected',
                category: 'transactional',
                user: null,
                email: $application->email,
                subject: 'Application Update - Zapmed',
                body: "Dear Dr. {$application->first_name} {$application->last_name},\n\n" .
                    "Thank you for your interest in joining Zapmed. After careful review, we are unable to approve your application at this time.\n\n" .
                    ($this->adminNotes ? "Reason: {$this->adminNotes}\n\n" : '') .
                    "You are welcome to reapply in the future.\n\n" .
                    "Kind regards,\nThe Zapmed Team",
                meta: ['doctor_application_id' => $application->id],
            ), 'email');
        } catch (\Exception $e) {
            // Continue
        }

        $this->viewingId = null;
        session()->flash('message', "Application from Dr. {$application->name} rejected.");
    }

    public function render()
    {
        $applications = DoctorApplication::when($this->statusFilter !== 'all', function ($q) {
            $q->where('status', $this->statusFilter);
        })
            ->latest()
            ->paginate(15);

        $counts = [
            'pending' => DoctorApplication::where('status', 'pending')->count(),
            'approved' => DoctorApplication::where('status', 'approved')->count(),
            'rejected' => DoctorApplication::where('status', 'rejected')->count(),
        ];

        return view('livewire.admin.doctor-applications', compact('applications', 'counts'));
    }
}
