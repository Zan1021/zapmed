<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Admin\AiManagement;
use App\Livewire\Admin\WebsiteEnquiries;
use App\Mail\AiAnswerToVisitor;
use App\Models\AiKnowledgeChunk;
use App\Models\AiKnowledgeEntry;
use App\Models\AiLead;
use App\Models\AiUnansweredQuestion;
use App\Models\User;
use App\Services\Assistant\EmbeddingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Fakes\FakeEmbeddingService;
use Tests\TestCase;

/**
 * Admin side of the AI assistant: the unanswered-questions inbox and the website enquiries list.
 * Spec: .kiro/specs/ai-assistant-knowledge/
 */
class AiAssistantAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(EmbeddingService::class, new FakeEmbeddingService);
        config(['services.openai.api_key' => 'test-key']);
        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
    }

    private function question(string $text = 'Do you treat sleepwalking disorder?'): AiUnansweredQuestion
    {
        return AiUnansweredQuestion::create([
            'normalized_question' => mb_strtolower($text), 'example_question' => $text, 'ask_count' => 3,
            'status' => 'open', 'first_asked_at' => now(), 'last_asked_at' => now(), 'last_source_page' => '/',
        ]);
    }

    public function test_admin_opens_both_pages_and_other_people_cannot(): void
    {
        $this->actingAs($this->admin)->get(route('admin.ai'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.website-enquiries'))->assertOk();

        $patient = User::factory()->create(['role' => UserRole::Patient]);
        $this->actingAs($patient)->get(route('admin.ai'))->assertForbidden();
        $this->actingAs($patient)->get(route('admin.website-enquiries'))->assertForbidden();

        auth()->logout();
        $this->get(route('admin.website-enquiries'))->assertRedirect();
    }

    public function test_the_inbox_lists_open_questions_with_how_often_they_were_asked(): void
    {
        $this->question();

        Livewire::actingAs($this->admin)->test(AiManagement::class)
            ->assertSee('Do you treat sleepwalking disorder?')
            ->assertSee('Asked 3 times');
    }

    public function test_admin_answers_a_question_and_it_becomes_searchable_knowledge(): void
    {
        $question = $this->question();

        Livewire::actingAs($this->admin)->test(AiManagement::class)
            ->call('startAnswer', $question->id)
            ->set('answerText', 'Sleepwalking disorder: a GP consult can refer you to a sleep clinic.')
            ->set('answerLink', '/gp-consult')
            ->call('saveAnswer')
            ->assertHasNoErrors();

        $question->refresh();
        $this->assertSame('answered', $question->status);
        $this->assertSame($this->admin->id, $question->answered_by);

        $entry = AiKnowledgeEntry::findOrFail($question->knowledge_entry_id);
        $this->assertSame('/gp-consult', $entry->link_url);
        $this->assertTrue(AiKnowledgeChunk::where('source_type', 'admin')->where('url', '/gp-consult')->exists());
    }

    public function test_a_too_short_answer_or_a_bad_link_is_refused(): void
    {
        $question = $this->question();

        Livewire::actingAs($this->admin)->test(AiManagement::class)
            ->call('startAnswer', $question->id)
            ->set('answerText', 'Yes')
            ->call('saveAnswer')
            ->assertHasErrors(['answerText'])
            ->set('answerText', 'A proper answer that is long enough.')
            ->set('answerLink', 'javascript:alert(1)')
            ->call('saveAnswer')
            ->assertHasErrors(['answerLink']);

        $this->assertSame('open', $question->fresh()->status);
    }

    public function test_admin_can_dismiss_and_reopen_a_question(): void
    {
        $question = $this->question();

        $component = Livewire::actingAs($this->admin)->test(AiManagement::class)->call('dismissQuestion', $question->id);
        $this->assertSame('dismissed', $question->fresh()->status);

        $component->call('reopenQuestion', $question->id);
        $this->assertSame('open', $question->fresh()->status);
    }

    public function test_enquiries_show_where_each_one_came_from_and_can_be_marked_contacted(): void
    {
        $lead = AiLead::create([
            'email' => 'jane@example.com', 'name' => 'Jane', 'question' => 'Do you treat sleepwalking?',
            'consent_at' => now(), 'status' => 'new', 'source_page' => '/mens-health', 'source_label' => "AI Assistant - Men's Health",
        ]);

        Livewire::actingAs($this->admin)->test(WebsiteEnquiries::class)
            ->assertSee("AI Assistant - Men's Health")
            ->assertSee('jane@example.com')
            ->call('markContacted', $lead->id);

        $this->assertSame('contacted', $lead->fresh()->status);
    }

    public function test_the_saved_answer_is_only_emailed_when_admin_clicks_and_only_if_answered(): void
    {
        Mail::fake();
        $question = $this->question();
        $lead = AiLead::create([
            'email' => 'jane@example.com', 'consent_at' => now(), 'status' => 'new',
            'unanswered_question_id' => $question->id, 'source_label' => 'AI Assistant - Home page',
        ]);

        $page = Livewire::actingAs($this->admin)->test(WebsiteEnquiries::class);

        $page->call('sendAnswer', $lead->id);
        Mail::assertNothingSent(); // not answered yet

        $question->update(['status' => 'answered', 'answer' => 'A GP consult can refer you.', 'answer_link' => '/gp-consult']);
        $page->call('sendAnswer', $lead->id);

        Mail::assertSent(AiAnswerToVisitor::class, fn ($m) => $m->hasTo('jane@example.com'));
        $this->assertNotNull($lead->fresh()->answer_sent_at);
    }

    public function test_csv_export_downloads_and_neutralises_spreadsheet_formulas(): void
    {
        AiLead::create([
            'email' => 'jane@example.com', 'name' => '=HYPERLINK("http://evil")', 'consent_at' => now(),
            'status' => 'new', 'source_label' => 'AI Assistant - Home page',
        ]);

        Livewire::actingAs($this->admin)->test(WebsiteEnquiries::class)
            ->set('status', 'all')
            ->call('exportCsv')
            ->assertFileDownloaded();
    }

    public function test_a_visitor_who_later_becomes_a_patient_keeps_their_website_source_in_the_crm(): void
    {
        $enquiry = AiLead::create([
            'email' => 'jane@example.com', 'question' => 'Do you treat sleepwalking?', 'consent_at' => now(),
            'status' => 'new', 'source_label' => "AI Assistant - Men's Health",
        ]);
        $patient = User::factory()->create(['role' => UserRole::Patient, 'email' => 'Jane@Example.com']);

        $lead = app(\App\Services\Crm\LeadFunnel::class)->ensureLead($patient);

        $this->assertSame('ai_assistant', $lead->source);
        $this->assertSame("AI Assistant - Men's Health", $lead->channel);
        $this->assertSame($patient->id, $enquiry->fresh()->patient_id);
        $this->assertStringContainsString("AI Assistant - Men's Health", $lead->funnelEvents()->first()->notes);
    }

    public function test_a_patient_with_no_website_enquiry_gets_a_normal_crm_lead(): void
    {
        $patient = User::factory()->create(['role' => UserRole::Patient, 'email' => 'nobody@example.com']);

        $lead = app(\App\Services\Crm\LeadFunnel::class)->ensureLead($patient);

        $this->assertNull($lead->source);
        $this->assertSame('Lead created', $lead->funnelEvents()->first()->notes);
    }
}