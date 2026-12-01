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
