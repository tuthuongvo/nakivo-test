'use strict';

const FIELDS = ['title', 'author', 'content'];
const byId = (id) => document.getElementById(id);
const form = byId('form');

let editingId = null; // null = creating a new article

/** Calls the API. Returns the parsed body, or throws an Error with .fields. */
async function api(method, path, data) {
  const options = { method };
  if (data !== undefined) {
    options.headers = { 'Content-Type': 'application/json' };
    options.body = JSON.stringify(data);
  }

  let response;
  try {
    response = await fetch(path, options);
  } catch {
    throw new Error('Cannot reach the server. Is it running?');
  }

  const body = response.status === 204 ? null : await response.json();
  if (!response.ok) {
    const error = new Error(body.error.message);
    error.fields = body.error.fields ?? {};
    throw error;
  }
  return body;
}

function showMessage(text, isError = false) {
  byId('message').textContent = text;
  byId('message').classList.toggle('error', isError);
}

function showFieldErrors(errors) {
  for (const field of FIELDS) {
    byId(`${field}-error`).textContent = errors[field] ?? '';
    form.elements[field].setAttribute('aria-invalid', String(field in errors));
  }
}

/** Fills the form to edit an article, or clears it when article is null. */
function setForm(article) {
  editingId = article?.id ?? null;
  for (const field of FIELDS) {
    form.elements[field].value = article?.[field] ?? '';
  }
  showFieldErrors({});
  byId('form-title').textContent = article ? `Edit article #${article.id}` : 'New article';
  byId('save').textContent = article ? 'Save' : 'Create';
  byId('cancel').hidden = article === null;
}

function renderArticle(article) {
  const item = byId('article-template').content.cloneNode(true);

  // textContent, not innerHTML: text from users must never run as HTML.
  item.querySelector('h3').textContent = article.title;
  item.querySelector('.meta').textContent =
    `#${article.id} · ${article.author} · ${new Date(article.created_at).toLocaleString()}`;
  item.querySelector('.content').textContent = article.content;

  item.querySelector('.edit').addEventListener('click', () => {
    setForm(article);
    form.elements.title.focus();
  });
  item.querySelector('.delete').addEventListener('click', () => deleteArticle(article));

  return item;
}

async function loadArticles() {
  const articles = await api('GET', '/articles');
  byId('list').replaceChildren(...articles.map(renderArticle));
  byId('list-title').textContent = `All articles (${articles.length})`;
}

async function deleteArticle(article) {
  if (!confirm(`Delete "${article.title}"?`)) {
    return;
  }
  try {
    await api('DELETE', `/articles/${article.id}`);
    if (editingId === article.id) {
      setForm(null);
    }
    await loadArticles();
    showMessage(`Article #${article.id} deleted.`);
  } catch (error) {
    showMessage(error.message, true);
  }
}

form.addEventListener('submit', async (event) => {
  event.preventDefault();
  const data = Object.fromEntries(new FormData(form));

  byId('save').disabled = true; // Prevents a double click from creating two articles.
  try {
    const saved = editingId === null
      ? await api('POST', '/articles', data)
      : await api('PUT', `/articles/${editingId}`, data);
    const action = editingId === null ? 'created' : 'updated';
    setForm(null);
    await loadArticles();
    showMessage(`Article #${saved.id} ${action}.`);
  } catch (error) {
    showFieldErrors(error.fields ?? {});
    showMessage(error.message, true);
  } finally {
    byId('save').disabled = false;
  }
});

byId('cancel').addEventListener('click', () => setForm(null));

loadArticles().catch((error) => showMessage(error.message, true));
