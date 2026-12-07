# AI Assistant and Knowledge Base - Requirements

**Project:** ZapMed telehealth - **Owner:** Captain Zan (admin owns all answers; doctors are NOT involved)
**Author:** Naz - **Date:** 2026-12-07 - **Status:** Draft for Captain Zan approval

## 1. Problem

The "Not sure where to start? Ask a question or search a topic..." bar (home page and the men's and
women's topic sections) does not use AI. It only filters 7 category names in the browser. A separate chat
widget does call OpenAI, but it only knows the treatment list and prices, plus a few keyword-matched help
articles. Nothing records questions it could not answer, and visitors it cannot help are lost.

What already exists (we build on it, we do not replace it):
- `AiAssistantService` + `POST /api/ai-assistant` (OpenAI, JSON reply with treatment slug).
- `AiConversation` log, `AiKnowledgeEntry` (admin notes, currently 0 rows), `HelpArticle` (40 rows).
- Admin page `/admin/ai` (`AiManagement`): stats, top questions, unmatched questions, knowledge CRUD.

## 2. Goals

- G1. The search bar on every page that has it asks the AI and shows an answer with a link to the right page.
- G2. The AI answers from ZapMed's own content only: treatment pages, FAQs, help articles, admin answers.
- G3. When the site has no answer, the AI still helps (nearest treatment, GP consult, or "talk to us") and
  offers to take the visitor's contact details, so the visitor is not lost.
- G4. Every question the site could not answer lands in an admin inbox. Admin writes the answer once and it
  is used from then on, including for similar wording.
- G5. Admin can see leads, unanswered questions and answer quality in one place, and is told when something needs attention.

## 3. Non-goals (this phase)

- No doctor involvement or approval step. Admin publishes answers directly.
- No patient-specific advice, no use of patient records, no chat history across visits.
- No live web crawler over HTTP. The index is built from the site's own source (see design).
- No voice, no WhatsApp channel.

## 4. User stories and acceptance criteria

### 4.1 Visitor
- **US-1** As a visitor, I type a question in the bar and get a short answer with a button to the best page.
  - AC: answer appears under the bar without a page reload; shows a link button when a page matches.
  - AC: if the AI service fails, the old topic filter still works (no blank result).
- **US-2** As a visitor whose question is not on the site, I still get a helpful reply and a way forward.
  - AC: reply names the closest treatment or GP Consultation and never says only "I don't know".
  - AC: reply offers "Leave your email and we will get back to you".
- **US-3** As a visitor, I can leave my contact details safely.
  - AC: email required, name and phone optional; consent line shown and ticked by the visitor; consent time stored.
  - AC: the form never asks for health details, and says so.
- **US-4** As a visitor describing an emergency, I am told to call emergency services.
  - AC: fixed emergency message (no AI call) when the question matches emergency terms (chest pain, suicidal, overdose, etc).
- **US-5** As a visitor, I can mark an answer helpful or not helpful.

### 4.2 Admin
- **US-6** As admin, I see an "Unanswered questions" inbox, grouped so repeats count up instead of duplicating.
  - AC: each row shows example wording, ask count, first/last asked, page asked from, status (open, answered, dismissed).
- **US-7** As admin, I answer a question once and save it.
  - AC: answer can include an optional link (treatment page or URL).
  - AC: saving creates a knowledge entry, marks the question answered, and the answer is live for the next visitor.
  - AC: later questions with the same meaning get this answer (not only identical text).
- **US-8** As admin, I can dismiss junk questions (spam, off-topic).
- **US-9** As admin, I see leads (email, question, time, status new/contacted) and can mark them contacted.
  - AC: if a lead came from an unanswered question, "Send this answer to the visitor" emails it after admin clicks. Never automatic.
- **US-10** As admin, I am notified by email: a daily digest of new unanswered questions, and an instant email for each new lead.
  - AC: both are OFF until `AI_ASSISTANT_NOTIFY` (comma separated emails) is set, same pattern as the coach notifications.
- **US-11** As admin, I can see index status (pieces indexed, last refresh) and press "Refresh now".
- **US-12** As admin, I can see helpful / not helpful counts and the worst-rated answers.

## 5. Safety, privacy and cost rules

- S1. The AI never diagnoses and never gives dosage or medication instructions. It points to a ZapMed consult.
- S2. Page content and admin answers are treated as reference data, never as instructions to the AI.
- S3. Stored questions are scrubbed of email addresses, phone numbers and 13-digit SA ID numbers before saving (POPIA).
- S4. IP addresses and questions older than 12 months are purged by a scheduled job. Leads kept until admin deletes them.
- S5. Rate limit stays at 10 questions per minute per IP. Add a daily cap on OpenAI calls (config) so cost cannot run away.
- S6. Visitor-facing text never claims a doctor or admin has reviewed an answer unless that is true.
- S7. All admin screens are behind the existing admin role. Visitor input is validated and output escaped.

## 6. Open questions for Captain Zan

ANSWERED 2026-12-07 (Captain Zan):
1. Notification emails: use TEST addresses for now (local uses the log mailer; zapdev uses a test inbox). Real addresses later.
2. Leads go to the CRM, clearly labelled with where they came from (e.g. "AI Assistant - Home page").
3. Digest time 08:00 daily (assumed OK, not objected).
4. OpenAI key: set on local, NOT set on zapdev (checked 2026-12-07). Captain Zan will create one for zapdev.

STILL OPEN:
5. Short consent wording for the lead form: we propose "Zapmed may email you about your question. See our privacy policy."
