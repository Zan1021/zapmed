<?php

namespace App\Livewire\Admin;

use App\Mail\AiAnswerToVisitor;
use App\Models\AiLead;
use App\Models\AiUnansweredQuestion;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CRM area: people who left their email through the AI assistant, labelled with where they came from.
 * Spec: .kiro/specs/ai-assistant-knowledge/ (design section 12).
 */
class WebsiteEnquiries extends Component
{
    use WithPagination;

    #[Url]
    public string $status = 'new'; // new | contacted | all

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function markContacted(int $id): void
    {
        AiLead::whereKey($id)->update(['status' => 'contacted']);
    }

    public function markNew(int $id): void
    {
        AiLead::whereKey($id)->update(['status' => 'new']);
    }

    /** Sends the admin's written answer to the visitor. Only runs when admin clicks the button. */
    public function sendAnswer(int $id): void
    {
        $lead = AiLead::findOrFail($id);
        $question = $lead->unanswered_question_id ? AiUnansweredQuestion::find($lead->unanswered_question_id) : null;

        if (! $question || $question->status !== AiUnansweredQuestion::ANSWERED || ! $question->answer) {
            session()->flash('message', 'This question has not been answered yet. Answer it under AI Assistant first.');

            return;
        }

        try {
            Mail::to($lead->email)->send(new AiAnswerToVisitor($lead, $question->answer, $question->answer_link));
        } catch (\Throwable $e) {
            report($e);
            session()->flash('message', 'The email could not be sent. Please try again.');

            return;
        }

        $lead->update(['answer_sent_at' => now(), 'status' => 'contacted']);
        session()->flash('message', 'Answer emailed to '.$lead->email.'.');
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = $this->query()->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Received', 'Email', 'Name', 'Phone', 'Came from', 'Question', 'Status']);
            foreach ($rows as $lead) {
                // Guard against spreadsheet formulas in visitor-typed text.
                $safe = fn (?string $v) => $v !== null && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v;
                fputcsv($out, [
                    $lead->created_at->format('Y-m-d H:i'), $lead->email, $safe($lead->name), $safe($lead->phone),
                    $lead->source_label, $safe($lead->question), $lead->status,
                ]);
            }
            fclose($out);
        }, 'website-enquiries-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function query()
    {
        return AiLead::query()
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->latest();
    }

    public function render()
    {
        $leads = $this->query()->paginate(20);

        // Visitors who later signed up as a patient.
        $patients = User::whereIn('email', $leads->pluck('email'))->pluck('id', 'email');

        return view('livewire.admin.website-enquiries', [
            'leads' => $leads,
            'patients' => $patients,
            'counts' => [
                'new' => AiLead::where('status', 'new')->count(),
                'contacted' => AiLead::where('status', 'contacted')->count(),
            ],
        ])->layout('layouts.app');
    }
}
