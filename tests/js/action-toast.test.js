import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/views/partials/action-toast.blade.php', import.meta.url), 'utf8')
    .replace(/^<script>\s*/, '').replace(/\s*<\/script>\s*$/, '');

function setup(mobile) {
    const listeners = new Map();
    const timers = [];
    const toasts = [];
    function element(tag) {
        const children = [];
        const node = {
            tag, children, className: '', attributes: {}, textContent: '', innerHTML: '',
            classList: { add(name) { node.className += ` ${name}`; } },
            setAttribute(name, value) { this.attributes[name] = value; },
            addEventListener(name, callback) { this[name] = callback; },
            appendChild(child) { children.push(child); },
            querySelector(selector) {
                if (selector === '.app-action-toast__text') return this.text;
                if (selector === '.app-action-toast__content') return this.content;
                if (selector === '.app-action-toast__action') return this.content.children.find(child => child.className === 'app-action-toast__action');
            },
            remove() { this.removed = true; },
        };
        if (tag === 'div') {
            node.text = { textContent: '' };
            node.content = { children: [], appendChild(child) { this.children.push(child); } };
        }
        return node;
    }
    const document = {
        createElement: element,
        body: { classList: { contains: () => mobile }, appendChild: toast => toasts.push(toast) },
    };
    const window = {
        location: { origin: 'https://example.test' },
        addEventListener: (name, callback) => listeners.set(name, callback),
        removeEventListener: name => listeners.delete(name),
        setTimeout: (callback, delay) => timers.push({ callback, delay }),
    };
    const context = vm.createContext({ window, document, URL });
    vm.runInContext(source, context);
    return { window, listeners, timers, toasts, context };
}

test('mobile registration notifications use the shared XP presentation and same-origin action', () => {
    const { listeners, timers, toasts } = setup(true);
    listeners.get('toast')({ detail: { text: 'Registado! +20 XP', actionUrl: '/despesa/1', actionLabel: 'Ver registo' } });
    const toast = toasts[0];
    assert.match(toast.className, /app-action-toast--xp/);
    assert.match(toast.innerHTML, /Registo criado/);
    assert.equal(toast.text.textContent, 'Registado! +20 XP');
    assert.equal(toast.content.children[0].href, 'https://example.test/despesa/1');
    assert.equal(timers[0].delay, 9000);
    assert.equal(toast.children[0].attributes['aria-label'], 'Fechar aviso');
    toast.children[0].click();
    assert.equal(toast.removed, true);
});

test('mobile errors remain distinguishable and external action links are not rendered', () => {
    const { listeners, timers, toasts } = setup(true);
    listeners.get('toast')({ detail: { variant: 'error', text: 'Erro ao guardar', actionUrl: 'https://other.test/' } });
    const toast = toasts[0];
    assert.match(toast.className, /app-action-toast--error/);
    assert.equal(toast.attributes.role, 'alert');
    assert.match(toast.innerHTML, />Erro</);
    assert.equal(toast.content.children.length, 0);
    assert.equal(timers[0].delay, 4200);
});

test('the site presentation stays unchanged and navigation does not duplicate listeners', () => {
    const { listeners, timers, toasts, context } = setup(false);
    vm.runInContext(source, context);
    assert.equal(listeners.size, 1);
    listeners.get('toast')({ detail: { text: 'Guardado' } });
    assert.equal(toasts.length, 1);
    assert.equal(toasts[0].className, 'app-action-toast');
    assert.equal(toasts[0].attributes.role, 'status');
    assert.equal(toasts[0].children.length, 0);
    timers[0].callback();
    assert.match(toasts[0].className, /app-action-toast--leaving/);
    timers[1].callback();
    assert.equal(toasts[0].removed, true);
});
