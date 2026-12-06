import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const quickActions = readFileSync(new URL('../../resources/views/livewire/mobile-quick-actions.blade.php', import.meta.url), 'utf8');

test('preloaded mobile shortcuts open without a form-loading request', async () => {
    const method = quickActions.match(/async openAction\(\{ action, label \}\) \{[\s\S]*?\n        \}/)[0];
    const events = [];
    const actions = {
        income: ['income', 'open-mobile-income-menu'],
        statement: ['statement', 'open-mobile-statement-import'],
        goal: ['goal', 'open-mobile-goal-create'],
        reminder: ['reminder', 'open-mobile-reminder-create'],
    };
    const $wire = {
        loaded: { income: true, statement: true, goal: true, reminder: true },
        loadAction: () => { throw new Error('unexpected form-loading request'); },
    };
    const component = vm.runInNewContext(`({ ${method} })`, {
        $wire,
        $dispatch: event => events.push(event),
    });
    component.actions = actions;
    component.loading = null;

    for (const action of Object.keys(actions)) {
        await component.openAction({ action, label: action });
    }

    assert.deepEqual(events, Object.values(actions).map(([, event]) => event));
    assert.equal(component.loading, null);
});

test('opening a recent record loads its editor and reports failures', async () => {
    const method = quickActions.match(/async openRecord\(\{ type, id \}\) \{[\s\S]*?\n        \}/)[0];
    const calls = [];
    const events = [];
    const $wire = {
        loaded: { goal: false, income: false },
        async openRecord(type, id) {
            calls.push([type, id]);
            if (id === 2) throw new Error('not found');
        },
    };
    const component = vm.runInNewContext(`({ ${method} })`, {
        $wire,
        $dispatch: (name, detail) => events.push([name, detail.text]),
    });
    component.loading = null;
    await component.openRecord({ type: 'goal', id: 1 });
    await component.openRecord({ type: 'income', id: 2 });
    assert.deepEqual(calls, [['goal', 1], ['income', 2]]);
    assert.equal(component.loading, null);
    assert.deepEqual(events, [['toast', 'Não foi possível abrir o registo. Tenta novamente.']]);
});

test('preloaded recent editors open without an extra loading request', async () => {
    const method = quickActions.match(/async openRecord\(\{ type, id \}\) \{[\s\S]*?\n        \}/)[0];
    const events = [];
    const component = vm.runInNewContext(`({ ${method} })`, {
        $wire: { loaded: { goal: true }, openRecord: () => { throw new Error('unexpected loading request'); } },
        $dispatch: (name, detail) => events.push([name, detail.id]),
    });
    component.loading = null;
    await component.openRecord({ type: 'goal', id: 7 });
    assert.deepEqual(events, [['mobile-open-recent-goal', 7]]);
});

test('the first goal and reminder forms open locally and later openings reset on the server', () => {
    for (const [file, event, method, state] of [
        ['goals-hub.blade.php', 'open-mobile-goal-create', 'openGoalModal', 'open'],
        ['hub/reminders.blade.php', 'open-mobile-reminder-create', 'openReminderModal', 'modal'],
    ]) {
        const view = readFileSync(new URL(`../../resources/views/livewire/${file}`, import.meta.url), 'utf8');
        const handler = view.match(new RegExp(`x-on:${event}\\.window="([^"]+)"`))[1];
        const calls = [];
        const context = { freshMobileForm: true, open: false, modal: false, $wire: { [method]: () => calls.push(method) } };
        context.show = () => { context.open = true; };

        vm.runInNewContext(handler, context);
        assert.equal(context[state], true);
        assert.deepEqual(calls, []);
        vm.runInNewContext(handler, context);
        assert.deepEqual(calls, [method]);
    }
});
