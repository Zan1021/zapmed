# AI Assistant and Knowledge Base - Tasks

**Reads with:** requirements.md, design.md (same folder). Status: PLAN ONLY, nothing built yet (2026-12-07).
Each phase ends with passing tests and a manual check on the local site (http://127.0.0.1:8000).
Approved to start 2026-12-07. Notification emails are TEST addresses for now. OpenAI key is NOT yet on zapdev (Captain Zan creating one); it is set locally.

## Phase 1 - Data and config
- [x] 1.1 `config/ai_assistant.php` with thresholds, caps, models, notify emails, retention, emergency terms.
- [x] 1.2 Migration + model `AiKnowledgeChunk`.
- [x] 1.3 Migration + model `AiUnansweredQuestion`.
- [x] 1.4 Migration + model `AiLead` (includes `source_label`).
- [x] 1.5 Migration: new columns on `ai_conversations` and `ai_knowledge_entries`.
- [x] 1.6 Model tests (scopes, casts, relations).

## Phase 2 - Knowledge index ("crawl")
- [x] 2.1 `EmbeddingService` (OpenAI embeddings, batching, retry, fake-able in tests).
- [x] 2.2 `ContentExtractor` per source (config treatments, Blade FAQ/content views, v3 html pages, help articles, admin entries): strip markup, split into pieces, attach URL.
- [x] 2.3 `php artisan assistant:reindex` with hash check so only changed pieces are re-embedded; `--force`, `--source=`.
- [x] 2.4 Observers: saving or deleting an `AiKnowledgeEntry` or `HelpArticle` updates its chunks.
- [~] 2.5 Nightly schedule DONE (routes/console.php). STILL TO DO at rollout: add `php artisan assistant:reindex` to the Forge deploy script.
- [x] 2.6 Tests: extractor output per source, unchanged hash skips embedding, deleted source removes chunk.

## Phase 3 - Retrieval and answering
- [x] 3.1 `KnowledgeRetriever` (cosine similarity over cached vectors, top K, score returned).
- [x] 3.2 Rework `AiAssistantService::ask()`: emergency check, retrieval, answer mode vs no-answer mode, new JSON shape, keep keyword fallback.
- [x] 3.3 PII scrubber for stored questions.
- [x] 3.4 `UnansweredQuestionService`: upsert with similarity dedupe, bump ask count.
- [x] 3.5 Controller: daily cap, new response fields, log `answered`, `answer_source`, `top_score`, hashed IP.
- [x] 3.6 Tests per design section 10 (answered, unanswered, repeat, emergency, OpenAI failure, cap, scrubber).

## Phase 4 - Leads and feedback endpoints
- [x] 4.1 `POST /api/ai-assistant/lead` (validation, consent required, throttled, honeypot field).
- [x] 4.2 `POST /api/ai-assistant/feedback` (conversation id + thumbs).
- [x] 4.3 Tests: lead requires email and consent, duplicate email within a minute ignored, feedback saved.

## Phase 5 - Visitor interface
- [x] 5.1 `resources/js/zapmed-ask.js`: submit handler, loading state, answer card, link button, thumbs, lead form, fallback to local filter on failure.
- [x] 5.2 Wire it into `zapmed-home.js` and `zapmed-home-v2.js` for `#care-search` and `.topic-search`.
- [x] 5.3 Styles in the existing home stylesheet (match the screenshot look: cream background, dark green button).
- [x] 5.4 Add lead offer to the old chat widget.
- [x] 5.5 Accessibility + phone width (390px) checked in Chrome.
- [x] 5.6 `npm run build`; Chrome check on home, men's and women's sections.

## Phase 6 - Admin screens
- [x] 6.1 Unanswered tab: list, Answer modal (answer + optional link), Dismiss, history.
- [x] 6.2 Saving an answer creates the knowledge entry + chunk and marks the question answered.
- [x] 6.3 Leads: list inside the CRM area ("Website enquiries" beside the funnel) with a clear source label, mark contacted, "Send this answer to the visitor" (manual), CSV export. Link to the patient's CrmLead when the same email signs up (design section 12).
- [x] 6.4 Quality tab and Index tab (status + Refresh now).
- [x] 6.5 Nav badge with open unanswered count.
- [x] 6.6 Extend `AdminPagesSmokeTest` for the new tabs (admin ok, patient and guest refused).

## Phase 7 - Notifications and housekeeping
- [x] 7.1 `assistant:send-digest` command + mail view; schedule 08:00 daily.
- [x] 7.2 New-lead mail to the notify list.
- [x] 7.3 `assistant:purge` (questions and hashed IPs older than 12 months); schedule weekly.
- [x] 7.4 Tests for digest content, empty digest sends nothing, notify list empty = off.

## Phase 8 - Rollout
- [x] 8.1 Full test suite green (currently 1518 pass / 3 skipped; keep it that way).
- [x] 8.2 Local end-to-end run in Chrome (answered, unanswered, lead, admin answer, same question again now answered).
- [x] 8.3 (DONE 2026-12-07, commits cc37da5 + 1879f4b) Captain Zan approves, then deploy to zapdev: migrate, `assistant:reindex`, set `AI_ASSISTANT_NOTIFY`, confirm OpenAI key.
- [ ] 8.4 After a week: review the first 100 real questions, tune the threshold, seed the first admin answers.

## Suggested first slice (smallest useful version)
Phases 1, 2, 3 and 5 give the visitor a working AI bar. Phase 6 (admin inbox) must follow straight away or the
unanswered questions have nowhere to go. Leads (4) and notifications (7) can come right after.

## STATUS 2026-12-07 (Naz)
Built and tested on LOCAL only, not committed, not on zapdev. Full suite 1545 pass / 3 skipped. Real OpenAI embeddings worked locally (106 pieces).
Still to do: 5.4 (lead offer in the old chat widget), phone-width check, CrmLead source copy on sign-up, rollout steps in Phase 8 (Forge key, migrate, reindex, AI_ASSISTANT_NOTIFY=1021media@gmail.com, deploy script line).
Note: public/build is tracked in git, so commit the rebuilt assets with the code.

## STATUS 2026-12-07 later (Naz): ON ZAPDEV
Live on zapdev. Key + AI_ASSISTANT_NOTIFY=1021media@gmail.com added to shared .env (backup .env.bak-before-ai-assistant-20261207), config cached, index built (106 pieces). Tested live: answer, unanswered -> inbox, lead -> Website Enquiries, digest email sent. Test data removed. GitHub checks green on 1879f4b.
Left: 8.4 (review first real questions after a week, tune threshold). Optional: add assistant:reindex to the Forge deploy script (nightly run + admin Refresh button cover it meanwhile).
Gotcha: public/build IS tracked in git and CI uses it. After adding a Vite entry, commit the rebuilt public/build or CI fails on the home page.
