/**
 * Assistant conversationnel : soumission asynchrone + gestion d'erreur robuste.
 *
 * Garantie : l'état « chargement » est TOUJOURS réinitialisé dans un bloc
 * `finally`, y compris en cas d'erreur réseau, d'erreur provider (timeout,
 * indisponibilité) ou de réponse invalide. Aucune réponse IA n'est simulée.
 */

/** @param {HTMLElement} form */
function getParts(form) {
    return {
        button: form.querySelector('[data-ai-submit]'),
        loading: form.querySelector('[data-ai-loading]'),
        errorBox: form.querySelector('[data-ai-error]') || null,
    };
}

/**
 * Soumet le formulaire en JSON et rend toujours la main proprement.
 *
 * @param {HTMLFormElement} form
 * @param {{fetchImpl?: typeof fetch, buildBody?: (form:HTMLFormElement)=>BodyInit, onSuccess?: (payload:any)=>void, onError?: (message:string)=>void}} [opts]
 * @returns {Promise<{ok:boolean, payload:any, error?:string}>}
 */
export async function submitAssistantForm(form, opts = {}) {
    const fetchImpl = opts.fetchImpl || (typeof fetch !== 'undefined' ? fetch.bind(globalThis) : null);
    const buildBody = opts.buildBody || ((target) => new FormData(target));
    const onSuccess = opts.onSuccess || defaultOnSuccess;
    const onError = opts.onError || defaultOnError;
    const { button, loading, errorBox } = getParts(form);

    const originalLabel = button ? (button.dataset.originalLabel || button.textContent || '') : '';

    // État de chargement
    if (button) {
        button.dataset.originalLabel = originalLabel;
        button.disabled = true;
        button.textContent = 'Envoi…';
    }
    if (loading) { loading.hidden = false; }
    if (errorBox) { errorBox.hidden = true; errorBox.textContent = ''; }

    const result = { ok: false, payload: null };

    try {
        if (!fetchImpl) { throw new Error('Fetch indisponible.'); }

        const data = buildBody(form);
        // Le CSRF est dans le corps (FormData) ; on demande explicitement du JSON.
        const response = await fetchImpl(form.action, {
            method: 'POST',
            body: data,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Reader-Assistant-Json': '1' },
            credentials: 'same-origin',
        });

        let payload = null;
        try { payload = await response.json(); } catch { payload = null; }
        result.payload = payload;

        // provider_unavailable renvoie une erreur JSON claire : on l'affiche tel quel, sans rien inventer.
        if ((payload && payload.status === 'provider_unavailable') || (payload && payload.error === 'provider_unavailable') || (payload && payload.error === 'provider_timeout')) {
            throw new Error(payload.message || 'Le service d’IA est actuellement indisponible. Aucune réponse IA n’est simulée.');
        }
        if (!response.ok) { throw new Error((payload && payload.message) || ('Erreur ' + response.status + '.')); }
        if (payload && payload.error) { throw new Error(payload.message || payload.error); }

        result.ok = true;
        onSuccess(payload);
    } catch (err) {
        result.ok = false;
        const message = err && err.message ? err.message : 'Une erreur est survenue. Réessayez.';
        onError(message, errorBox);
    } finally {
        // TOUJOURS sortir de l'état de chargement.
        if (button) {
            button.disabled = false;
            button.textContent = originalLabel || 'Envoyer';
        }
        if (loading) { loading.hidden = true; }
    }

    return result;
}

function defaultOnError(message, errorBox) {
    if (errorBox) { errorBox.hidden = false; errorBox.textContent = message; }
}

function defaultOnSuccess() {}

/** Installe les gestionnaires sur tous les formulaires `[data-ai-form]`. */
export function installReaderAssistant(root) {
    const scope = root || (typeof document !== 'undefined' ? document : null);
    if (!scope) { return; }
    scope.querySelectorAll('[data-ai-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            // Progressive enhancement : sans JS le formulaire POSTe normalement.
            event.preventDefault();
            void submitAssistantForm(form, {
                onSuccess: (payload) => renderReaderAssistantResult(form, payload),
            });
        });
    });
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => installReaderAssistant());
    } else {
        installReaderAssistant();
    }
}

/**
 * Crée la liste de conversation si la page a démarré sans historique.
 * @param {HTMLElement} section
 * @returns {HTMLOListElement|null}
 */
function ensureConversationList(section) {
    let list = section.querySelector('.conversation');
    if (list) { return list; }

    const container = section.querySelector('.conversation-section');
    if (!container) { return null; }

    list = document.createElement('ol');
    list.className = 'conversation';
    list.setAttribute('aria-label', 'Historique de conversation');
    container.appendChild(list);

    return list;
}

/**
 * Affiche les livres réels retournés par le contrôleur (mêmes liens que le rendu Twig).
 * @param {HTMLElement} section
 * @param {any[]} books
 */
function renderBooks(section, books) {
    const references = section.querySelector('[data-ai-references]');
    if (!references) { return; }

    const list = references.querySelector('ul');
    if (!list) { return; }

    list.textContent = '';

    if (!Array.isArray(books) || books.length === 0) {
        references.hidden = true;
        return;
    }

    // URL réelle générée par Twig avec l'id 0 : on remplace le dernier segment par l'id réel.
    const urlTemplate = section.dataset.catalogueUrl || '/catalogue/book/0';

    books.forEach((book) => {
        const li = document.createElement('li');

        const link = document.createElement('a');
        link.href = urlTemplate.replace(/[^/]+$/, encodeURIComponent(String(book.id)));
        link.textContent = book.titre || ('Livre #' + book.id);
        li.appendChild(link);

        li.appendChild(document.createTextNode(' — ' + (book.auteur || 'Auteur non renseigné') + ' — '));

        const badge = document.createElement('span');
        badge.className = 'badge badge-' + (book.disponible ? 'success' : 'danger');
        badge.textContent = book.disponibilite || (book.disponible ? 'Disponible' : 'Indisponible');
        li.appendChild(badge);

        li.appendChild(document.createTextNode(' (' + (book.quantite ?? 0) + ' exemplaire(s))'));
        list.appendChild(li);
    });

    references.hidden = false;
}

/**
 * Met à jour la conversation, les livres réels et la réponse depuis un payload JSON.
 * Tout est inséré via textContent : aucune donnée serveur n'est interprétée comme du HTML.
 *
 * @param {HTMLFormElement} form
 * @param {any} payload
 */
export function renderReaderAssistantResult(form, payload) {
    const section = form.closest('.reader-assistant') || document;
    const empty = section.querySelector('.ai-empty');

    if (payload && Array.isArray(payload.conversation)) {
        const conversationList = ensureConversationList(section);

        if (empty) { empty.hidden = payload.conversation.length !== 0; }

        if (conversationList) {
            conversationList.hidden = payload.conversation.length === 0;
            conversationList.textContent = '';

            payload.conversation.forEach((m) => {
                const li = document.createElement('li');
                li.className = 'message message-' + (m.role === 'user' ? 'student' : 'assistant');

                const author = document.createElement('span');
                author.className = 'message-author';
                author.textContent = m.role === 'user' ? 'Vous' : 'Assistant IA';

                const p = document.createElement('p');
                p.textContent = m.content;

                li.appendChild(author);
                li.appendChild(p);
                conversationList.appendChild(li);
            });
        }
    }

    if (payload) {
        renderBooks(section, payload.books);

        // La question a bien été prise en compte : on vide le champ pour la suite.
        const textarea = form.querySelector('textarea[name="message"]');
        if (textarea) { textarea.value = ''; }
    }
}
