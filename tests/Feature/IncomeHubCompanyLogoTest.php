<?php

use App\\Livewire\\IncomeHub;
use App\\Models\\RecurringIncome;
use App\\Models\\User;
use App\\Models\\Workspace;
use Illuminate\\Http\\UploadedFile;
use Illuminate\\Support\\Facades\\Storage;
use Livewire\\Livewire;

test('salary configuration stores and reuses the employer logo across salaries for the same company', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    Livewire::test(IncomeHub::class)
        ->set('recDescription', 'MIND')
        ->set('recSalaryGross', 1500)
        ->set('recDay', 25)
        ->set('recCompanyLogoFile', UploadedFile::fake()->image('mind.png'))
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $firstSalary = RecurringIncome::query()
        ->where('workspace_id', $workspace->id)
        ->where('source', 'emprego')
        ->firstOrFail();
    $firstLogoPath = $firstSalary->metadata['company_logo_path'] ?? null;

    expect($firstLogoPath)->not->toBeNull()
        ->and($firstSalary->metadata['company_name'])->toBe('MIND');
    Storage::disk('public')->assertExists($firstLogoPath);

    Livewire::test(IncomeHub::class)
        ->set('recDescription', 'MIND')
        ->set('recSalaryGross', 1700)
        ->set('recDay', 25)
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $secondSalary = RecurringIncome::query()
        ->where('workspace_id', $workspace->id)
        ->where('source', 'emprego')
        ->whereKeyNot($firstSalary->id)
        ->firstOrFail();

    expect($secondSalary->metadata['company_logo_path'])->toBe($firstLogoPath);

    Livewire::test(IncomeHub::class)
        ->call('editFixed', $firstSalary->id)
        ->assertSet('recCompanyLogoPath', $firstLogoPath)
        ->set('recCompanyLogoFile', UploadedFile::fake()->image('mind-atualizado.png'))
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $updatedLogoPath = $firstSalary->fresh()->metadata['company_logo_path'];

    expect($updatedLogoPath)->not->toBe($firstLogoPath)
        ->and($secondSalary->fresh()->metadata['company_logo_path'])->toBe($updatedLogoPath);
    Storage::disk('public')->assertExists($updatedLogoPath);
});
