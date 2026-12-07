/*
 * "Ask a question or search a topic" bar -> AI assistant.
 * Spec: .kiro/specs/ai-assistant-knowledge/
 *
 * Works by intercepting the submit of the existing search forms (#care-search and the men's/women's .topic-search)
 * before their old local topic filter runs. If the assistant cannot be reached, the form is re-submitted with a
 * flag so the old filter still does its job. This file is its own Vite entry so it survives regeneration of the
 * home page scripts.
 */
import '../css/zapmed-ask.css';

const FORM_SELECTOR = '#care-search, .topic-search';
const LOCAL_FLAG = 'zmLocal';
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

async function post(url, body) {
  const res = await fetch(url, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-TOKEN': csrf(),
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: JSON.stringify(body),
  });
  let data = null;
  try {
    data = await res.json();
  } catch (e) {
    /* not json */
  }
  return { ok: res.ok, status: res.status, data };
}

function el(tag, attrs = {}, ...children) {
  const node = document.createElement(tag);
  for (const [key, value] of Object.entries(attrs)) {
    if (value === null || value === undefined || value === false) continue;
    if (key === 'class') node.className = value;
    else if (key === 'text') node.textContent = value;
    else node.setAttribute(key, value === true ? '' : value);
  }
  for (const child of children) {
    if (child) node.append(child);
  }
  return node;
}

/** Where the answer card goes for a given form. */
function resultsFor(form) {
  if (form.id === 'care-search') {
    return document.getElementById('search-results');
  }
  let box = form.parentElement.querySelector(':scope > .zm-ask-results');
  if (!box) {
    box = el('div', { class: 'zm-ask-results' });
    form.after(box);
  }
  return box;
}

function renderLoading(box) {
  box.replaceChildren(el('p', { class: 'zm-ask-loading', role: 'status', text: 'Looking through our information...' }));
}

function renderAnswer(box, form, question, data) {
  const card = el('div', { class: 'zm-ask-card', role: 'region', 'aria-label': 'Answer to your question' });

  card.append(el('p', { class: 'zm-ask-question', text: question }));

  const paragraphs = String(data.response || '').split(/\n{2,}|\n/).filter(Boolean);
  const answer = el('div', { class: 'zm-ask-answer' });
  paragraphs.forEach((p) => answer.append(el('p', { text: p })));
  card.append(answer);

  if (data.page_url) {
    const label = data.page_title ? `Go to ${data.page_title}` : 'Go to this page';
    card.append(el('a', { class: 'zm-ask-link', href: data.page_url, text: `${label} \u2192` }));
  }

  if (data.conversation_id) {
    card.append(feedbackRow(data.conversation_id));
  }

  if (data.needs_lead_offer) {
    card.append(leadForm(data));
  }

  card.append(el('p', { class: 'zm-ask-note', text: 'This is general information, not medical advice. No personal health details are needed here.' }));

  box.replaceChildren(card);
  // Let screen readers know there is a new answer without stealing focus from the search box.
  card.setAttribute('tabindex', '-1');
}

function feedbackRow(conversationId) {
  const row = el('div', { class: 'zm-ask-feedback' }, el('span', { text: 'Was this helpful?' }));
  const thanks = el('span', { class: 'zm-ask-thanks', role: 'status' });

  [['Yes', 1], ['No', -1]].forEach(([label, value]) => {
    const btn = el('button', { type: 'button', class: 'zm-ask-thumb', text: label });
    btn.addEventListener('click', async () => {
      row.querySelectorAll('button').forEach((b) => { b.disabled = true; });
      await post('/api/ai-assistant/feedback', { conversation_id: conversationId, value }).catch(() => {});
      thanks.textContent = 'Thank you.';
    });
    row.append(btn);
  });

  row.append(thanks);
  return row;
}

function leadForm(data) {
  const wrap = el('form', { class: 'zm-ask-lead', novalidate: true });
  const id = `zm-lead-${Math.random().toString(36).slice(2, 8)}`;

  wrap.append(
    el('h3', { text: 'Want a personal answer?' }),
    el('p', { text: 'Leave your email and our team will get back to you. Please do not include health details.' }),
    el('label', { for: `${id}-email`, text: 'Email' }),
    el('input', { id: `${id}-email`, name: 'email', type: 'email', autocomplete: 'email', required: true, maxlength: '190' }),
    el('label', { for: `${id}-name`, text: 'Name (optional)' }),
    el('input', { id: `${id}-name`, name: 'name', type: 'text', autocomplete: 'name', maxlength: '100' }),
    el('label', { for: `${id}-phone`, text: 'Phone (optional)' }),
    el('input', { id: `${id}-phone`, name: 'phone', type: 'tel', autocomplete: 'tel', maxlength: '30' }),
    // Trap for bots: real visitors never see or fill this.
    el('div', { class: 'zm-ask-trap', 'aria-hidden': 'true' }, el('input', { name: 'website', type: 'text', tabindex: '-1', autocomplete: 'off' })),
  );

  const consentId = `${id}-consent`;
  const consent = el('label', { class: 'zm-ask-consent', for: consentId },
    el('input', { id: consentId, name: 'consent', type: 'checkbox' }),
    el('span', {}, 'Zapmed may email me about my question. See our '),
  );
  consent.querySelector('span').append(el('a', { href: '/privacy-policy', target: '_blank', rel: 'noopener', text: 'privacy policy' }), '.');
  wrap.append(consent);

  const message = el('p', { class: 'zm-ask-lead-msg', role: 'status' });
  const button = el('button', { type: 'submit', class: 'zm-ask-submit', text: 'Send my question' });
  wrap.append(button, message);

  wrap.addEventListener('submit', async (e) => {
    e.preventDefault();
    message.textContent = '';
    const form = new FormData(wrap);
    const email = String(form.get('email') || '').trim();

    if (!email || !/^\S+@\S+\.\S+$/.test(email)) {
      message.textContent = 'Please enter a valid email address.';
      return;
    }
    if (!form.get('consent')) {
      message.textContent = 'Please tick the box so we can email you.';
      return;
    }

    button.disabled = true;
    try {
      const res = await post('/api/ai-assistant/lead', {
        email,
        name: form.get('name') || null,
        phone: form.get('phone') || null,
        consent: true,
        website: form.get('website') || '',
        conversation_id: data.conversation_id || null,
        question_id: data.question_id || null,
        page: location.pathname,
      });
      if (res.ok) {
        wrap.replaceChildren(el('p', { class: 'zm-ask-lead-done', role: 'status', text: 'Thank you. Our team will be in touch by email.' }));
        return;
      }
      message.textContent = res.data?.message || 'Sorry, that did not go through. Please check your details and try again.';
    } catch (err) {
      message.textContent = 'Sorry, that did not go through. Please try again.';
    }
    button.disabled = false;
  });

  return wrap;
}

/** Hand the question back to the old local topic filter. */
function useLocalFilter(form) {
  const box = resultsFor(form);
  if (box && form.id !== 'care-search') box.replaceChildren();
  form.dataset[LOCAL_FLAG] = '1';
  form.requestSubmit();
}

async function ask(form) {
  const input = form.querySelector('input');
  const question = (input?.value || '').trim();

  // Empty or one-word-fragment searches keep their old behaviour (show all topics).
  if (question.length < 3) {
    useLocalFilter(form);
    return;
  }

  const box = resultsFor(form);
  const button = form.querySelector('button');

  if (button) button.disabled = true;
  renderLoading(box);

  try {
    const res = await post('/api/ai-assistant', { message: question, page: location.pathname });

    if (res.status === 429 && res.data?.response) {
      renderAnswer(box, form, question, { ...res.data, needs_lead_offer: false, conversation_id: null });
      return;
    }
    if (!res.ok || !res.data?.response) {
      throw new Error('assistant unavailable');
    }
    renderAnswer(box, form, question, res.data);
  } catch (err) {
    useLocalFilter(form);
  } finally {
    if (button) button.disabled = false;
  }
}

// Capture phase on document so this runs before the old handlers on the form itself.
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (!(form instanceof HTMLFormElement) || !form.matches(FORM_SELECTOR)) return;

  if (form.dataset[LOCAL_FLAG] === '1') {
    delete form.dataset[LOCAL_FLAG]; // let the old local filter run this once
    return;
  }

  e.preventDefault();
  e.stopImmediatePropagation();
  ask(form);
}, true);
