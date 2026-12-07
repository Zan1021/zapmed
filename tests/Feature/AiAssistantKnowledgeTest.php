<?php

namespace Tests\Feature;

use App\Mail\AiLeadReceived;
use App\Mail\AiUnansweredDigest;
use App\Models\AiConversation;
use App\Models\AiKnowledgeChunk;
use App\Models\AiKnowledgeEntry;
use App\Models\AiLead;
use App\Models\AiUnansweredQuestion;
use App\Services\Assistant\EmbeddingService;
use App\Services\Assistant\KnowledgeIndexer;
use App\Services\Assistant\PiiScrubber;
use App\Services\Assistant\UnansweredQuestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Fakes\FakeEmbeddingService;
use Tests\TestCase;

/**
 * Spec: .kiro/specs/ai-assistant-knowledge/. No real OpenAI calls: embeddings are faked, chat is Http::fake()d.
 */
class AiAssistantKnowledgeTest extends TestCase
{
    use RefreshDatabase;

    private FakeEmbeddingService $fake;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fake = new FakeEmbeddingService;
        $this->app->instance(EmbeddingService::class, $this->fake);

        config([
            'services.openai.api_key' => 'test-key',
            'ai_assistant.notify_emails' => [],
            'ai_assistant.answer_threshold' => 0.45,
        ]);
        Cache::flush();
        RateLimiter::clear('ai-assistant:127.0.0.1');
    }

    private function fakeChat(bool $canAnswer, ?string $pageUrl = '/acne-treatment', string $text = 'Here is some help.'): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory); // a later fake must replace an earlier one
        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => json_encode([
                    'response' => $text,
                    'can_answer' => $canAnswer,
                    'page_url' => $pageUrl,
                    'page_title' => 'Acne',
                ])]]],
            ]),
        ]);
    }

    private function addAnswer(string $title, string $content, ?string $link = null): AiKnowledgeEntry
    {
        return AiKnowledgeEntry::create([
            'title' => $title, 'category' => 'faq', 'content' => $content, 'link_url' => $link, 'is_active' => true,
        ]);
    }

    // ---- index ----

    public function test_reindex_builds_pieces_from_site_content_and_skips_unchanged_ones(): void
    {
        $first = app(KnowledgeIndexer::class)->reindex(['treatment', 'faq', 'page']);

        $this->assertGreaterThan(20, $first['pieces']);
        $this->assertSame($first['pieces'], $first['embedded']);
        $this->assertTrue(AiKnowledgeChunk::where('source_type', 'treatment')->where('url', '/acne-treatment')->exists());
        $this->assertTrue(AiKnowledgeChunk::where('source_type', 'faq')->exists());

        $callsAfterFirst = $this->fake->calls;
        $second = app(KnowledgeIndexer::class)->reindex(['treatment', 'faq', 'page']);

        $this->assertSame(0, $second['embedded']);
        $this->assertSame($first['pieces'], $second['unchanged']);
        $this->assertSame($callsAfterFirst, $this->fake->calls, 'unchanged pieces must not be embedded again');
    }

    public function test_saving_an_admin_answer_indexes_it_and_deleting_removes_it(): void
    {
        $entry = $this->addAnswer('Do you accept medical aid?', 'Zapmed is cash pay. You can claim from your medical aid savings.');

        $this->assertTrue(AiKnowledgeChunk::where('source_type', 'admin')->where('source_ref', 'entry:'.$entry->id)->exists());

        $entry->update(['is_active' => false]);
        $this->assertFalse(AiKnowledgeChunk::where('source_type', 'admin')->exists());

        $entry->update(['is_active' => true]);
        $this->assertTrue(AiKnowledgeChunk::where('source_type', 'admin')->exists());

        $entry->delete();
        $this->assertFalse(AiKnowledgeChunk::where('source_type', 'admin')->exists());
    }

    // ---- answering ----

    public function test_a_question_the_site_can_answer_is_answered_and_not_added_to_the_inbox(): void
    {
        $this->addAnswer('Do you accept medical aid?', 'Zapmed is cash pay. You can claim from your medical aid savings.', '/faq');
        $this->fakeChat(true, '/faq', 'We are cash pay.');

        $this->postJson('/api/ai-assistant', ['message' => 'Do you accept medical aid payments?', 'page' => '/'])
            ->assertOk()
            ->assertJsonPath('needs_lead_offer', false)
            ->assertJsonPath('page_url', '/faq');

        $this->assertSame(0, AiUnansweredQuestion::count());
        $this->assertTrue(AiConversation::first()->answered);
    }

    public function test_a_question_the_site_cannot_answer_goes_to_the_inbox_and_offers_the_lead_form(): void
    {
        $this->fakeChat(false, '/gp-consult', 'I do not have specific information on that yet.');

        $this->postJson('/api/ai-assistant', ['message' => 'Do you treat sleepwalking disorder?', 'page' => '/mens-health'])
            ->assertOk()
            ->assertJsonPath('needs_lead_offer', true)
            ->assertJsonPath('page_url', '/gp-consult');

        $this->assertSame(1, AiUnansweredQuestion::count());
        $this->assertSame('/mens-health', AiUnansweredQuestion::first()->last_source_page);
        $this->assertFalse(AiConversation::first()->answered);
    }

    public function test_the_same_unanswered_question_counts_up_instead_of_adding_rows(): void
    {
        $this->fakeChat(false, null);

        foreach (['Do you treat sleepwalking disorder?', 'do you treat sleepwalking disorder', 'Sleepwalking disorder, do you treat it?'] as $q) {
            $this->postJson('/api/ai-assistant', ['message' => $q])->assertOk();
        }

        $this->assertSame(1, AiUnansweredQuestion::count());
        $this->assertSame(3, AiUnansweredQuestion::first()->ask_count);
    }

    public function test_after_admin_answers_the_next_similar_question_is_answered(): void
    {
        $this->fakeChat(false, null);
        $this->postJson('/api/ai-assistant', ['message' => 'Do you treat sleepwalking disorder?'])->assertOk();
        $question = AiUnansweredQuestion::firstOrFail();

        app(UnansweredQuestionService::class)->answer($question, 'Sleepwalking disorder: a GP consult can refer you to a sleep clinic.', '/gp-consult', null);

        $this->assertSame('answered', $question->fresh()->status);
        $this->assertTrue(AiKnowledgeEntry::where('source_question_id', $question->id)->exists());
        $this->fakeChat(true, '/gp-consult', 'A GP consult can refer you.');
        $this->postJson('/api/ai-assistant', ['message' => 'Can you help with sleepwalking disorder?'])
            ->assertOk()
            ->assertJsonPath('needs_lead_offer', false);

        $this->assertSame(0, AiUnansweredQuestion::open()->count());
    }

    public function test_emergency_wording_gets_the_fixed_reply_and_never_calls_the_ai(): void
    {
        Http::fake();

        $this->postJson('/api/ai-assistant', ['message' => 'I have chest pain and cannot breathe'])
            ->assertOk()
            ->assertJsonPath('needs_lead_offer', false)
            ->assertJsonFragment(['response' => config('ai_assistant.emergency_reply')]);

        Http::assertNothingSent();
        $this->assertSame(0, AiUnansweredQuestion::count());
    }

    public function test_when_the_ai_service_fails_the_visitor_still_gets_a_reply_and_the_question_is_kept(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'down'], 500)]);

        $this->postJson('/api/ai-assistant', ['message' => 'Do you treat sleepwalking disorder?'])
            ->assertOk()
            ->assertJsonPath('needs_lead_offer', true)
            ->assertJsonStructure(['response', 'page_url', 'conversation_id']);

        $this->assertSame(1, AiUnansweredQuestion::count());
    }

    public function test_the_ai_never_links_to_a_page_that_does_not_exist(): void
    {
        $this->addAnswer('Do you accept medical aid?', 'Zapmed is cash pay.');
        $this->fakeChat(true, '/totally-made-up-page');

        $this->postJson('/api/ai-assistant', ['message' => 'Do you accept medical aid?'])
            ->assertOk()
            ->assertJsonPath('page_url', null);
    }

    public function test_the_daily_cap_stops_ai_calls_but_not_the_visitor(): void
    {
        config(['ai_assistant.daily_call_cap' => 0]);
        Http::fake();

        $this->postJson('/api/ai-assistant', ['message' => 'I want to lose weight'])
            ->assertOk()
            ->assertJsonPath('page_url', '/weight-loss');

        Http::assertNothingSent();
    }

    // ---- privacy ----

    public function test_contact_details_are_removed_from_stored_questions(): void
    {
        $this->fakeChat(false, null);

        $this->postJson('/api/ai-assistant', ['message' => 'Call me on 082 123 4567 or mail jane@example.com about sleepwalking disorder'])->assertOk();

        $stored = AiConversation::first()->question.' '.AiUnansweredQuestion::first()->example_question;
        $this->assertStringNotContainsString('jane@example.com', $stored);
        $this->assertStringNotContainsString('082 123 4567', $stored);
        $this->assertNotSame('127.0.0.1', AiConversation::first()->ip_address);
    }

    public function test_the_scrubber_removes_emails_phones_and_id_numbers(): void
    {
        $text = PiiScrubber::scrub('me a@b.co, +27 82 123 4567, 0821234567, ID 8001015009087 ok');

        $this->assertStringNotContainsString('a@b.co', $text);
        $this->assertStringNotContainsString('4567', $text);
        $this->assertStringNotContainsString('8001015009087', $text);
        $this->assertStringContainsString('ok', $text);
    }

    // ---- leads and feedback ----

    public function test_a_lead_needs_an_email_and_consent(): void
    {
        $this->postJson('/api/ai-assistant/lead', ['email' => 'not-an-email', 'consent' => true])->assertStatus(422);
        $this->postJson('/api/ai-assistant/lead', ['email' => 'jane@example.com'])->assertStatus(422);
        $this->assertSame(0, AiLead::count());
    }

    public function test_a_lead_is_saved_with_a_clear_source_label_and_admin_is_emailed_when_notifications_are_on(): void
    {
        Mail::fake();
        config(['ai_assistant.notify_emails' => ['1021media@gmail.com']]);

        $this->fakeChat(false, null);
        $ask = $this->postJson('/api/ai-assistant', ['message' => 'Do you treat sleepwalking disorder?', 'page' => '/mens-health'])->json();

        $this->postJson('/api/ai-assistant/lead', [
            'email' => 'Jane@Example.com', 'name' => 'Jane', 'consent' => true, 'page' => '/mens-health',
            'conversation_id' => $ask['conversation_id'], 'question_id' => $ask['question_id'],
        ])->assertOk();

        $lead = AiLead::firstOrFail();
        $this->assertSame('jane@example.com', $lead->email);
        $this->assertSame("AI Assistant - Men's Health", $lead->source_label);
        $this->assertSame($ask['question_id'], $lead->unanswered_question_id);
        $this->assertNotNull($lead->consent_at);

        Mail::assertSent(AiLeadReceived::class, fn ($m) => $m->hasTo('1021media@gmail.com'));
    }

    public function test_a_home_page_lead_is_labelled_home_page_and_no_email_is_sent_when_notifications_are_off(): void
    {
        Mail::fake();

        $this->postJson('/api/ai-assistant/lead', ['email' => 'jane@example.com', 'consent' => true, 'page' => '/'])->assertOk();

        $this->assertSame('AI Assistant - Home page', AiLead::first()->source_label);
        Mail::assertNothingSent();
    }

    public function test_the_hidden_trap_field_and_double_submits_do_not_create_extra_leads(): void
    {
        $this->postJson('/api/ai-assistant/lead', ['email' => 'bot@example.com', 'consent' => true, 'website' => 'http://spam'])->assertOk();
        $this->assertSame(0, AiLead::count());

        $this->postJson('/api/ai-assistant/lead', ['email' => 'jane@example.com', 'consent' => true])->assertOk();
        $this->postJson('/api/ai-assistant/lead', ['email' => 'jane@example.com', 'consent' => true])->assertOk();
        $this->assertSame(1, AiLead::count());
    }

    public function test_feedback_is_saved(): void
    {
        $c = AiConversation::create(['question' => 'q', 'response' => 'r']);

        $this->postJson('/api/ai-assistant/feedback', ['conversation_id' => $c->id, 'value' => -1])->assertOk();
        $this->assertSame(-1, (int) $c->fresh()->feedback);

        $this->postJson('/api/ai-assistant/feedback', ['conversation_id' => $c->id, 'value' => 5])->assertStatus(422);
    }

    // ---- housekeeping ----

    public function test_digest_is_off_without_emails_and_sends_each_question_only_once(): void
    {
        Mail::fake();
        AiUnansweredQuestion::create([
            'normalized_question' => 'q', 'example_question' => 'Do you treat sleepwalking?', 'ask_count' => 2,
            'status' => 'open', 'first_asked_at' => now(), 'last_asked_at' => now(),
        ]);

        $this->artisan('assistant:send-digest')->assertSuccessful();
        Mail::assertNothingSent();

        config(['ai_assistant.notify_emails' => ['1021media@gmail.com']]);
        $this->artisan('assistant:send-digest')->assertSuccessful();
        Mail::assertSent(AiUnansweredDigest::class, 1);

        $this->artisan('assistant:send-digest')->assertSuccessful();
        Mail::assertSent(AiUnansweredDigest::class, 1);
    }

    public function test_purge_removes_old_conversations_only(): void
    {
        $old = AiConversation::create(['question' => 'old', 'response' => 'r']);
        $old->forceFill(['created_at' => now()->subMonths(13)])->save();
        AiConversation::create(['question' => 'new', 'response' => 'r']);

        $this->artisan('assistant:purge')->assertSuccessful();

        $this->assertSame(['new'], AiConversation::pluck('question')->all());
    }
}
