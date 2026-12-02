import test from 'node:test';
import assert from 'node:assert/strict';

import { submitAssistantForm } from '../../assets/reader_assistant.js';

/**
 * Faux formulaire minimal : suffit pour tester le contrat « finally » sans navigateur.
 */
function makeForm() {
    const button = { dataset: {}, disabled: false, textContent: 'Envoyer' };
    const loading = { hidden: true };
    const errorBox = { hidden: true, textContent: '' };
    const elements = {
        '[data-ai-submit]': button,
        '[data-ai-loading]': loading,
        '[data-ai-error]': errorBox,
    };

    const form = {
        action: '/student/reader-assistant',
        querySelector(selector) {
            return elements[selector] ?? null;
        },
        closest() {
            return null;
        },
    };

    return { form, button, loading, errorBox };
}

const body = () => new URLSearchParams({ message: 'Bonjour' });

test('le chargement est visible pendant l’appel puis réinitialisé après succès', async () => {
    const { form, button, loading, errorBox } = makeForm();
    let resolveFetch;
    let requestOptions;
    let successPayload;
    const pending = new Promise((resolve) => { resolveFetch = resolve; });

    const promise = submitAssistantForm(form, {
        fetchImpl: (url, options) => {
            assert.equal(url, '/student/reader-assistant');
            requestOptions = options;
            return pending;
        },
        buildBody: body,
        onSuccess: (payload) => { successPayload = payload; },
    });

    // Pendant l'attente : bouton désactivé + indicateur visible.
    assert.equal(button.disabled, true);
    assert.equal(button.textContent, 'Envoi…');
    assert.equal(loading.hidden, false);
    assert.equal(requestOptions.headers.Accept, 'application/json');
    assert.equal(requestOptions.headers['X-Reader-Assistant-Json'], '1');

    resolveFetch({
        ok: true,
        status: 200,
        json: async () => ({ status: 'ok', message: 'Réponse réelle.', conversation: [], books: [] }),
    });

    const result = await promise;

    assert.equal(result.ok, true);
    assert.deepEqual(successPayload, { status: 'ok', message: 'Réponse réelle.', conversation: [], books: [] });
    assert.equal(button.disabled, false);
    assert.equal(button.textContent, 'Envoyer');
    assert.equal(loading.hidden, true);
    assert.equal(errorBox.hidden, true);
});

test('une erreur réseau sort du chargement et affiche un message', async () => {
    const { form, button, loading, errorBox } = makeForm();

    const result = await submitAssistantForm(form, {
        fetchImpl: async () => { throw new TypeError('Failed to fetch'); },
        buildBody: body,
    });

    assert.equal(result.ok, false);
    assert.equal(button.disabled, false);
    assert.equal(button.textContent, 'Envoyer');
    assert.equal(loading.hidden, true);
    assert.equal(errorBox.hidden, false);
    assert.match(errorBox.textContent, /Failed to fetch/);
});

test('un provider indisponible en JSON sort du chargement et affiche l’erreur claire', async () => {
    const { form, button, loading, errorBox } = makeForm();

    const result = await submitAssistantForm(form, {
        fetchImpl: async () => ({
            ok: false,
            status: 503,
            json: async () => ({
                status: 'provider_unavailable',
                error: 'provider_unavailable',
                message: 'Le service d’IA est actuellement indisponible. Aucune réponse IA n’est simulée.',
            }),
        }),
        buildBody: body,
    });

    assert.equal(result.ok, false);
    assert.equal(button.disabled, false);
    assert.equal(loading.hidden, true);
    assert.equal(errorBox.hidden, false);
    assert.match(errorBox.textContent, /indisponible/);
    assert.match(errorBox.textContent, /Aucune réponse IA n’est simulée/);
});

test('une réponse HTTP non JSON sort aussi du chargement', async () => {
    const { form, button, loading, errorBox } = makeForm();

    const result = await submitAssistantForm(form, {
        fetchImpl: async () => ({
            ok: false,
            status: 500,
            json: async () => { throw new SyntaxError('not json'); },
        }),
        buildBody: body,
    });

    assert.equal(result.ok, false);
    assert.equal(button.disabled, false);
    assert.equal(loading.hidden, true);
    assert.equal(errorBox.hidden, false);
    assert.match(errorBox.textContent, /Erreur 500/);
});
