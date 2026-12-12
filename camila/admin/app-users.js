// app-users.js
import { html, render } from "../js/lit-html/lit-html.js";

const root = document.getElementById("app");

if (typeof WorkTableClient !== "function") {
  render(html`<div class="notification is-danger">WorkTableClient non disponibile</div>`, root);
  throw Error("WorkTableClient non disponibile");
}

const api = WorkTableClient(window.APP_CONFIG || {});

const t = (key, ...args) => {
  let s = window.I18N?.[key] ?? key;
  args.forEach(a => { s = s.replace('%s', a); });
  return s;
};

// ── State ──────────────────────────────────────────────────────────────────

const state = {
  users:     [],
  page:      1,
  size:      20,
  search:    "",
  loading:   false,
  error:     null,
  modal:     null,   // null | { mode: 'create'|'edit'|'reset'|'token', user?: {} }
  saving:    false,
  saveError: null,
  view:      "users",   // "users" | "audit" (login log, read-only)
  audit: {
    rows: [], total: 0, page: 1, size: 25,
    enabled: true, loading: false, error: null,
    f: { username: "", event: "", result: "", from: "", to: "" },
  },
};

// ── API ────────────────────────────────────────────────────────────────────

async function loadUsers() {
  state.loading = true;
  state.error   = null;
  mount();
  try {
    const params = { page: state.page, size: state.size };
    if (state.search.trim()) params.username = state.search.trim();
    const res = await api.call("GET", "/users", null, params);
    state.users = res.records ?? [];
  } catch (e) {
    state.error = e?.payload?.message ?? e?.message ?? t("users.error.load");
  }
  state.loading = false;
  mount();
}

// Login log (specs/auth/login-audit.md): administrators only, read-only.
async function loadAudit() {
  const a = state.audit;
  a.loading = true;
  a.error   = null;
  mount();
  try {
    const params = { page: a.page, size: a.size };
    for (const k of ["username", "event", "result", "from", "to"]) {
      if (a.f[k]) params[k] = a.f[k];
    }
    if (params.from) params.from = utcBound(params.from, "00:00:00");
    if (params.to)   params.to   = utcBound(params.to, "23:59:59");
    const res = await api.call("GET", "/login-audit", null, params);
    a.rows    = res.records ?? [];
    a.total   = parseInt(res.results ?? 0, 10) || 0;
    a.enabled = res.enabled !== false;
  } catch (e) {
    a.error = e?.payload?.message ?? e?.message ?? t("users.audit.error.load");
  }
  a.loading = false;
  mount();
}

function showView(v) {
  state.view = v;
  if (v === "audit") { state.audit.page = 1; loadAudit(); } else { mount(); }
}

function openAuditFor(username) {
  state.audit.f = { username, event: "", result: "", from: "", to: "" };
  showView("audit");
}

async function saveUser(data) {
  state.saving    = true;
  state.saveError = null;
  mount();
  try {
    if (state.modal.mode === "create") {
      await api.call("POST", "/users", data);
    } else if (state.modal.mode === "edit") {
      const { username, ...fields } = data;
      await api.call("PATCH", `/users/${username}`, fields);
    } else if (state.modal.mode === "reset") {
      await api.call("POST", `/users/${data.username}/reset-password`, { password: data.password });
    } else if (state.modal.mode === "token") {
      await api.call("PATCH", `/users/${data.username}`, { token: data.token });
    }
    state.modal  = null;
    state.saving = false;
    await loadUsers();
  } catch (e) {
    state.saving    = false;
    state.saveError = e?.payload?.message ?? e?.message ?? t("users.error.save");
    mount();
  }
}

// ── Modal helpers ──────────────────────────────────────────────────────────

function openCreate() { state.modal = { mode: "create", user: {} }; state.saveError = null; mount(); }
function openEdit(u)   { state.modal = { mode: "edit",   user: { ...u } }; state.saveError = null; mount(); }
function openReset(u)  { state.modal = { mode: "reset",  user: { username: u.username } }; state.saveError = null; mount(); }
function openToken(u)  { state.modal = { mode: "token",  user: { username: u.username, token: "" } }; state.saveError = null; mount(); }
function closeModal()  { state.modal = null; state.saveError = null; mount(); }

async function deleteUser(username) {
  if (!confirm(t("users.delete.confirm", username))) return;
  try {
    await api.call("DELETE", `/users/${username}`);
    await loadUsers();
  } catch (e) {
    state.error = e?.payload?.message ?? e?.message ?? t("users.error.delete");
    mount();
  }
}

// Removes the user's two-step verification and closes their session: a user of
// a required group sets it up again at the next login.
async function resetMfa(username) {
  if (!confirm(t("users.mfa.reset.confirm", username))) return;
  try {
    await api.call("POST", `/users/${encodeURIComponent(username)}/reset-mfa`);
    await loadUsers();
  } catch (e) {
    state.error = e?.payload?.message ?? e?.message ?? t("users.error.save");
    mount();
  }
}

function handleSubmit(e) {
  e.preventDefault();
  const data = Object.fromEntries(new FormData(e.target).entries());
  if (data.level) data.level = parseInt(data.level, 10);
  saveUser(data);
}

// ── Templates ──────────────────────────────────────────────────────────────

function levelLabel(l) { return parseInt(l) === 1 ? t("users.level.admin") : t("users.level.default"); }

function onCreateLevelChange(e) {
  const grp = e.target.closest('form').querySelector('input[name="grp"]');
  if (grp) grp.value = e.target.value === '1' ? '' : 'default';
}

function ModalCreate() {
  return html`
    <div class="field"><label class="label">${t("users.field.username")} *</label>
      <input class="input is-small" type="text" name="username" required autocomplete="off"></div>
    <div class="field"><label class="label">${t("users.field.password")} *</label>
      <input class="input is-small" type="password" name="password" required autocomplete="new-password"></div>
    <div class="columns">
      <div class="column field"><label class="label">${t("users.field.name")}</label>
        <input class="input is-small" type="text" name="name"></div>
      <div class="column field"><label class="label">${t("users.field.surname")}</label>
        <input class="input is-small" type="text" name="surname"></div>
    </div>
    <div class="columns">
      <div class="column field"><label class="label">${t("users.field.group")}</label>
        <input class="input is-small" type="text" name="grp" value="default"></div>
      <div class="column field"><label class="label">${t("users.field.level")}</label>
        <div class="select is-small is-fullwidth"><select name="level" @change=${onCreateLevelChange}>
          <option value="5">${t("users.level.default")}</option>
          <option value="1">${t("users.level.admin")}</option>
        </select></div>
      </div>
    </div>`;
}

function ModalEdit(u) {
  return html`
    <input type="hidden" name="username" value="${u.username}">
    <div class="field"><label class="label">${t("users.field.username")}</label>
      <input class="input is-small" type="text" value="${u.username}" disabled></div>
    <div class="columns">
      <div class="column field"><label class="label">${t("users.field.name")}</label>
        <input class="input is-small" type="text" name="name" value="${u.name ?? ""}"></div>
      <div class="column field"><label class="label">${t("users.field.surname")}</label>
        <input class="input is-small" type="text" name="surname" value="${u.surname ?? ""}"></div>
    </div>
    <div class="columns">
      <div class="column field"><label class="label">${t("users.field.group")}</label>
        <input class="input is-small" type="text" name="grp" value="${u.grp ?? "default"}"></div>
      <div class="column field"><label class="label">${t("users.field.level")}</label>
        <div class="select is-small is-fullwidth"><select name="level">
          <option value="5" ?selected=${parseInt(u.level) !== 1}>${t("users.level.default")}</option>
          <option value="1" ?selected=${parseInt(u.level) === 1}>${t("users.level.admin")}</option>
        </select></div>
      </div>
    </div>`;
}

function ModalReset(u) {
  return html`
    <input type="hidden" name="username" value="${u.username}">
    <div class="field"><label class="label">${t("users.field.new_password_for")} <strong>${u.username}</strong></label>
      <input class="input is-small" type="password" name="password" required autocomplete="new-password"></div>`;
}

function ModalToken(u) {
  function generate(e) {
    e.preventDefault();
    state.modal.user.token = crypto.randomUUID();
    mount();
  }
  return html`
    <input type="hidden" name="username" value="${u.username}">
    <article class="message is-warning is-small mb-3">
      <div class="message-body">${t("users.token.hint")}</div>
    </article>
    <div class="field">
      <label class="label">${t("users.token.label")} — <strong>${u.username}</strong></label>
      <div class="field has-addons mb-0">
        <div class="control is-expanded">
          <input class="input is-small is-family-monospace" type="text" name="token"
            .value=${u.token} required autocomplete="off"
            placeholder="${t("users.token.placeholder")}">
        </div>
        <div class="control">
          <button class="button is-small is-info is-light" type="button" @click=${generate}>
            ${t("users.token.generate")}
          </button>
        </div>
      </div>
    </div>`;
}

function Modal() {
  if (!state.modal) return html``;
  const { mode, user } = state.modal;
  const titles = { create: t("users.modal.create"), edit: t("users.modal.edit"), reset: t("users.modal.reset"), token: t("users.modal.token") };
  return html`
    <div class="modal is-active">
      <div class="modal-background" @click=${closeModal}></div>
      <div class="modal-card">
        <header class="modal-card-head">
          <p class="modal-card-title">${titles[mode]}</p>
          <button class="delete" type="button" @click=${closeModal}></button>
        </header>
        <form @submit=${handleSubmit}>
          <section class="modal-card-body" style="font-size:0.85rem">
            ${mode === "create" ? ModalCreate() : ""}
            ${mode === "edit"   ? ModalEdit(user) : ""}
            ${mode === "reset"  ? ModalReset(user) : ""}
            ${mode === "token"  ? ModalToken(user) : ""}
            ${state.saveError ? html`
              <article class="message is-danger mt-3">
                <div class="message-body">${state.saveError}</div>
              </article>` : ""}
          </section>
          <footer class="modal-card-foot">
            <button class="button is-primary is-small" type="submit" ?disabled=${state.saving}>
              ${state.saving ? t("users.saving") : t("save")}
            </button>
            <button class="button is-small" type="button" @click=${closeModal}>${t("cancel")}</button>
          </footer>
        </form>
      </div>
    </div>`;
}

function UsersView() {
  return html`
    <div class="level mb-3">
      <div class="level-left">
        <div class="level-item">
          <input class="input" type="text" placeholder="${t("users.search.placeholder")}"
            .value=${state.search}
            @input=${e => { state.search = e.target.value; state.page = 1; loadUsers(); }}>
        </div>
      </div>
      <div class="level-right">
        <div class="level-item">
          <button class="button is-primary is-small" @click=${openCreate}>
            <span class="icon"><i class="ri-add-line"></i></span>
            <span>${t("users.new")}</span>
          </button>
        </div>
      </div>
    </div>

    ${state.error ? html`
      <article class="message is-danger"><div class="message-body">${state.error}</div></article>` : ""}

    ${state.loading ? html`<progress class="progress is-small is-primary"></progress>` : ""}

    <table class="table is-fullwidth is-striped is-hoverable">
      <thead><tr>
        <th>Username</th><th>Nome</th><th>Cognome</th><th>Gruppo</th><th>Livello</th><th>Token</th><th>MFA</th><th></th>
      </tr></thead>
      <tbody>
        ${state.users.length === 0 && !state.loading
          ? html`<tr><td colspan="8" class="has-text-centered has-text-grey">${t("users.empty")}</td></tr>`
          : state.users.map(u => html`
            <tr>
              <td><strong>${u.username}</strong></td>
              <td>${u.name ?? ""}</td>
              <td>${u.surname ?? ""}</td>
              <td>${u.grp ? html`<span class="tag">${u.grp}</span>` : ""}</td>
              <td>${u.level != null && u.level !== "" ? html`<span class="tag ${parseInt(u.level) === 1 ? "is-warning" : "is-light"}">${levelLabel(u.level)}</span>` : ""}</td>
              <td>${u.has_token == 1 ? html`<span class="tag is-info is-light"><span class="icon is-small"><i class="ri-key-line"></i></span></span>` : ""}</td>
              <td>${u.has_mfa == 1 ? html`<span class="tag is-success is-light" title=${t("users.mfa.on")}><span class="icon is-small"><i class="ri-shield-keyhole-line"></i></span></span>` : ""}</td>
              <td class="has-text-right">
                <div class="buttons is-right">
                  <button class="button is-small is-info is-light" @click=${() => openEdit(u)}>${t("edit")}</button>
                  <button class="button is-small is-warning is-light" @click=${() => openReset(u)}>${t("users.reset.button")}</button>
                  <button class="button is-small is-primary is-light" @click=${() => openToken(u)}>${t("users.token.button")}</button>
                  <button class="button is-small is-light" @click=${() => openAuditFor(u.username)}>${t("users.audit.button")}</button>
                  ${u.has_mfa == 1 ? html`<button class="button is-small is-warning is-light" @click=${() => resetMfa(u.username)}>${t("users.mfa.reset.button")}</button>` : ""}
                  <button class="button is-small is-danger is-light" @click=${() => deleteUser(u.username)}>${t("delete")}</button>
                </div>
              </td>
            </tr>`)}
      </tbody>
    </table>

    <nav class="pagination is-small" role="navigation">
      <button class="pagination-previous button" ?disabled=${state.page <= 1}
        @click=${() => { state.page--; loadUsers(); }}>${t("users.prev")}</button>
      <button class="pagination-next button" ?disabled=${state.users.length < state.size}
        @click=${() => { state.page++; loadUsers(); }}>${t("users.next")}</button>
      <ul class="pagination-list">
        <li><span class="pagination-link is-current">${t("users.page")} ${state.page}</span></li>
      </ul>
    </nav>`;
}

// ── Login log ─────────────────────────────────────────────────────────────

const AUDIT_EVENTS = ["login_ok", "login_fail", "mfa_required", "mfa_fail", "mfa_locked",
  "api_login_ok", "api_login_fail", "apikey_fail", "oauth_allow", "oauth_deny", "logout"];

function eventTag(ev) {
  const cls = ["login_ok", "api_login_ok", "oauth_allow"].includes(ev) ? "is-success is-light"
    : ["login_fail", "mfa_fail", "mfa_locked", "api_login_fail", "apikey_fail", "oauth_deny"].includes(ev) ? "is-danger is-light"
    : ev === "mfa_required" ? "is-info is-light" : "is-light";
  return html`<span class="tag ${cls}">${t("users.audit.ev." + ev)}</span>`;
}

// Stored in UTC ("YYYY-MM-DD HH:MM:SS"); shown in the browser's time zone.
function auditTime(ts) {
  if (!ts) return "";
  const d = new Date(String(ts).replace(" ", "T") + "Z");
  return isNaN(d) ? String(ts) : d.toLocaleString();
}

// The date filters are days in the browser's time zone, like the times shown:
// each day's first or last second is sent as the UTC time the server compares.
function utcBound(day, time) {
  const d = new Date(day + "T" + time);
  return isNaN(d) ? day : d.toISOString().slice(0, 19).replace("T", " ");
}

function setAuditFilter(k, v) {
  state.audit.f[k] = v;
  state.audit.page = 1;
  loadAudit();
}

function AuditView() {
  const a = state.audit;
  const pages = Math.max(1, Math.ceil(a.total / a.size));
  return html`
    ${!a.enabled && a.rows.length === 0 && !a.loading && !a.error ? html`
      <article class="message is-warning"><div class="message-body">${t("users.audit.off")}</div></article>` : ""}
    ${!a.enabled && a.rows.length > 0 ? html`
      <article class="message is-warning is-small"><div class="message-body">${t("users.audit.off.rows")}</div></article>` : ""}

    <div class="columns is-multiline is-variable is-2 mb-2">
      <div class="column is-3"><div class="field"><label class="label is-small">${t("users.audit.filter.user")}</label>
        <input class="input is-small" type="text" .value=${a.f.username} @change=${e => setAuditFilter("username", e.target.value.trim())}></div></div>
      <div class="column is-3"><div class="field"><label class="label is-small">${t("users.audit.filter.event")}</label>
        <div class="select is-small is-fullwidth"><select @change=${e => setAuditFilter("event", e.target.value)}>
          <option value="" ?selected=${a.f.event === ""}>${t("users.audit.filter.all")}</option>
          ${AUDIT_EVENTS.map(ev => html`<option value=${ev} ?selected=${a.f.event === ev}>${t("users.audit.ev." + ev)}</option>`)}
        </select></div></div></div>
      <div class="column is-2"><div class="field"><label class="label is-small">${t("users.audit.filter.result")}</label>
        <div class="select is-small is-fullwidth"><select @change=${e => setAuditFilter("result", e.target.value)}>
          <option value="" ?selected=${a.f.result === ""}>${t("users.audit.filter.all")}</option>
          <option value="ok" ?selected=${a.f.result === "ok"}>${t("users.audit.filter.ok")}</option>
          <option value="fail" ?selected=${a.f.result === "fail"}>${t("users.audit.filter.fail")}</option>
        </select></div></div></div>
      <div class="column is-2"><div class="field"><label class="label is-small">${t("users.audit.filter.from")}</label>
        <input class="input is-small" type="date" .value=${a.f.from} @change=${e => setAuditFilter("from", e.target.value)}></div></div>
      <div class="column is-2"><div class="field"><label class="label is-small">${t("users.audit.filter.to")}</label>
        <input class="input is-small" type="date" .value=${a.f.to} @change=${e => setAuditFilter("to", e.target.value)}></div></div>
    </div>

    ${a.error ? html`<article class="message is-danger"><div class="message-body">${a.error}</div></article>` : ""}
    ${a.loading ? html`<progress class="progress is-small is-primary"></progress>` : ""}

    <table class="table is-fullwidth is-striped is-hoverable is-narrow" style="font-size:0.85rem">
      <thead><tr>
        <th>${t("users.audit.col.time")}</th><th>${t("users.audit.col.event")}</th><th>${t("users.audit.col.user")}</th>
        <th>${t("users.audit.col.channel")}</th><th>${t("users.audit.col.ip")}</th><th>${t("users.audit.col.reason")}</th>
      </tr></thead>
      <tbody>
        ${a.rows.length === 0 && !a.loading
          ? html`<tr><td colspan="6" class="has-text-centered has-text-grey">${t("users.audit.empty")}</td></tr>`
          : a.rows.map(r => html`
            <tr>
              <td style="white-space:nowrap">${auditTime(r.ts)}</td>
              <td>${eventTag(r.event)}</td>
              <td style="word-break:break-all">${r.username ? html`<strong>${r.username}</strong>` : html`<span class="has-text-grey">—</span>`}</td>
              <td>${r.channel}</td>
              <td class="is-family-monospace">${r.ip}</td>
              <td class="is-family-monospace has-text-grey" title=${r.user_agent ?? ""}>${r.reason ?? ""}</td>
            </tr>`)}
      </tbody>
    </table>

    <nav class="pagination is-small" role="navigation">
      <button class="pagination-previous button" ?disabled=${a.page <= 1}
        @click=${() => { a.page--; loadAudit(); }}>${t("users.prev")}</button>
      <button class="pagination-next button" ?disabled=${a.page >= pages}
        @click=${() => { a.page++; loadAudit(); }}>${t("users.next")}</button>
      <ul class="pagination-list">
        <li><span class="pagination-link is-current">${t("users.page")} ${a.page} / ${pages} (${a.total})</span></li>
      </ul>
    </nav>`;
}

function App() {
  return html`
    ${Modal()}
    <div class="box mb-4">
      <h3 class="title is-4 mb-0">
        <span class="icon is-medium" style="vertical-align: middle; margin-right: 0.4rem;">
          <i class="ri-user-settings-line ri-lg"></i>
        </span>
        ${t("users.title")}
      </h3>
    </div>
    <div class="tabs is-boxed mb-3">
      <ul>
        <li class=${state.view === "users" ? "is-active" : ""}><a @click=${() => showView("users")}>${t("users.audit.back")}</a></li>
        <li class=${state.view === "audit" ? "is-active" : ""}><a @click=${() => showView("audit")}>
          <span class="icon is-small"><i class="ri-history-line"></i></span><span>${t("users.audit.tab")}</span></a></li>
      </ul>
    </div>
    ${state.view === "audit" ? AuditView() : UsersView()}`;
}

function mount() { render(App(), root); }

loadUsers();
