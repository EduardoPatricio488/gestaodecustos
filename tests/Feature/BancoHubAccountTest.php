<?php

use App\Livewire\BancoHub;
use App\Livewire\MobileQuickActions;
use App\Models\BankAccount;
use App\Models\Income;
use App\Models\User;
use App\Models\Workspace;
use Dompdf\Dompdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('bank hub still imports IBAN proofs with the shared parser', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $workspace = Workspace::create(['name' => 'Finanças', 'owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $pdf = new Dompdf;
    $pdf->loadHtml('<p>TITULAR PESSOA TESTE IBAN PT50 0018 0000 1234 5678 9015 4 BIC TOTAPTPL</p>');
    $pdf->render();

    Livewire::test(BancoHub::class)
        ->call('openAccountModal')
        ->set('accountEntryMode', 'proof')
        ->set('ibanProof', UploadedFile::fake()->createWithContent('comprovativo.pdf', $pdf->output()))
        ->assertHasNoErrors()
        ->assertSet('acc_iban', 'PT50001800001234567890154')
        ->assertSet('acc_bank_name', 'Santander')
        ->assertSet('acc_holder', 'PESSOA TESTE')
        ->assertSet('accountEntryMode', 'manual')
        ->assertSee('Comprovativo lido. Confirma os dados');
});

test('bank hub creates an account without mass assigning a null id', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    Livewire::test(BancoHub::class)
        ->set('modalType', 'account')
        ->set('acc_name', 'Santander')
        ->set('acc_type', 'corrente')
        ->set('acc_balance', 100)
        ->set('acc_currency', 'EUR')
        ->set('acc_color', '#6366f1')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('bank_accounts', [
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'name' => 'Santander',
        'balance' => 100,
    ]);
});

test('editing an account shows the calculated balance without allowing it to be changed', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create(['name' => 'Finanças pessoais', 'owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $account = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id,
        'name' => 'Conta', 'type' => 'corrente', 'balance' => 100, 'currency' => 'EUR',
    ]);
    Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'Receita', 'amount' => 25, 'received_at' => now()->toDateString(),
    ]);

    $hub = Livewire::test(BancoHub::class)
        ->call('openAccountModal', $account->id)
        ->assertSet('acc_current_balance', 125.0)
        ->assertSeeHtml('id="acc_balance" type="number" value="125.00" readonly')
        ->assertSee('O saldo é atualizado automaticamente e não pode ser alterado aqui.')
        ->set('acc_name', 'Conta atualizada')
        ->set('acc_balance', 999)
        ->call('save')
        ->assertHasErrors(['acc_balance' => 'prohibited']);
    expect($account->fresh()->balance)->toBe(100.0);

    $account->increment('balance', 30);
    $hub->set('acc_balance', null)->call('save')->assertHasNoErrors();
    expect($account->fresh()->balance)->toBe(130.0)
        ->and($account->fresh()->name)->toBe('Conta atualizada');
});

test('bank hub deletes an account from the current personal workspace', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $account = BankAccount::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'name' => "Conta d'uso diário",
        'type' => 'corrente',
        'balance' => 100,
        'currency' => 'EUR',
    ]);

    Livewire::test(BancoHub::class)
        ->assertSee("Eliminar conta Conta d'uso diário")
        ->assertSee('pointer-events-none absolute inset-0')
        ->assertSee('aria-label="Editar conta', false)
        ->call('deleteAccount', $account->id)
        ->assertHasNoErrors();

    expect(BankAccount::find($account->id))->toBeNull();
});

test('bank hub cannot delete another users personal account', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $owner->id,
        'type' => 'personal',
    ]);
    $owner->forceFill(['current_workspace_id' => $workspace->id])->save();
    $otherUser->forceFill(['current_workspace_id' => $workspace->id])->save();
    $account = BankAccount::create([
        'workspace_id' => $workspace->id,
        'user_id' => $otherUser->id,
        'name' => 'Conta privada',
        'type' => 'corrente',
        'balance' => 100,
        'currency' => 'EUR',
    ]);
    $this->actingAs($owner);

    expect(fn () => Livewire::test(BancoHub::class)->call('deleteAccount', $account->id))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(BankAccount::withoutGlobalScopes()->find($account->id))->not->toBeNull();
});

test('mobile bank shortcut creates an account with an IBAN proof when none exists', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $workspace = Workspace::create(['name' => 'Finanças', 'owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    Livewire::test(MobileQuickActions::class)
        ->call('loadAction', 'bank')
        ->assertSet('loaded.bank-account', true)
        ->assertDispatched('open-mobile-bank-shortcut');

    $pdf = new Dompdf;
    $pdf->loadHtml('<p>TITULAR PESSOA TESTE IBAN PT50 0018 0000 1234 5678 9015 4 BIC TOTAPTPL</p>');
    $pdf->render();

    Livewire::test(BancoHub::class, ['mobileMode' => true])
        ->dispatch('open-mobile-bank-shortcut')
        ->assertSet('showMobileAccountChooser', false)
        ->assertSet('showModal', true)
        ->assertSee('Nova Conta Bancária')
        ->assertSee('Importar Comprovativo de IBAN')
        ->set('accountEntryMode', 'proof')
        ->set('ibanProof', UploadedFile::fake()->createWithContent('comprovativo.pdf', $pdf->output()))
        ->assertHasNoErrors()
        ->assertSet('acc_iban', 'PT50001800001234567890154')
        ->set('acc_name', 'Conta móvel')
        ->set('acc_balance', 125)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('dashboard-record-created');

    $this->assertDatabaseHas('bank_accounts', [
        'workspace_id' => $workspace->id, 'user_id' => $user->id,
        'name' => 'Conta móvel', 'iban' => 'PT50001800001234567890154', 'balance' => 125,
    ]);
});

test('mobile bank chooser lists only owned accounts and supports editing or creating', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $workspace = Workspace::create(['name' => 'Finanças', 'owner_id' => $owner->id, 'type' => 'personal']);
    $owner->forceFill(['current_workspace_id' => $workspace->id])->save();
    $other->forceFill(['current_workspace_id' => $workspace->id])->save();
    $account = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $owner->id,
        'name' => 'Conta pessoal', 'bank_name' => 'Banco A', 'type' => 'corrente', 'balance' => 100,
    ]);
    BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $owner->id,
        'name' => 'Conta poupança', 'type' => 'poupanca', 'balance' => 200,
    ]);
    $foreign = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $other->id,
        'name' => 'Conta privada', 'type' => 'corrente', 'balance' => 50,
    ]);
    $this->actingAs($owner);

    $hub = Livewire::test(BancoHub::class, ['mobileMode' => true])
        ->dispatch('open-mobile-bank-shortcut')
        ->assertSet('showMobileAccountChooser', true)
        ->assertSet('showModal', false)
        ->assertSee('Conta pessoal')
        ->assertSee('Conta poupança')
        ->assertSee('Banco A')
        ->assertDontSee('Conta privada')
        ->call('openAccountModal', $account->id)
        ->assertSet('showMobileAccountChooser', false)
        ->assertSet('editingId', $account->id)
        ->assertSee('Saldo atual')
        ->set('acc_name', 'Conta editada')
        ->call('save')
        ->assertHasNoErrors()
        ->dispatch('open-mobile-bank-shortcut')
        ->assertSee('Conta editada')
        ->call('openAccountModal')
        ->assertSet('editingId', null)
        ->assertSet('acc_name', '')
        ->assertSee('Saldo inicial');

    expect($account->fresh()->name)->toBe('Conta editada');
    $hub->call('openAccountModal', $foreign->id)->assertNotFound();
});

test('mobile bank shortcut denies viewers', function () {
    $owner = User::factory()->create();
    $workspace = Workspace::create(['name' => 'Finanças', 'owner_id' => $owner->id, 'type' => 'personal']);
    $viewer = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $workspace->users()->attach($viewer->id, ['role' => 'viewer']);
    $this->actingAs($viewer);

    Livewire::test(MobileQuickActions::class)->call('loadAction', 'bank')->assertForbidden();
    Livewire::test(BancoHub::class, ['mobileMode' => true])->dispatch('open-mobile-bank-shortcut')->assertForbidden();
    Livewire::test(BancoHub::class, ['mobileMode' => true])->call('openAccountModal')->assertForbidden();
    Livewire::test(BancoHub::class, ['mobileMode' => true])
        ->set('modalType', 'account')
        ->call('save')
        ->assertForbidden();
});
