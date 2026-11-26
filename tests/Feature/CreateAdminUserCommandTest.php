<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\CreateAdminUserCommand;
use App\Models\User;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

final class CreateAdminUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_hashed_admin_which_can_authenticate_and_access_the_production_panel(): void
    {
        $password = 'Local-admin-test-123!';
        $this->artisan('app:create-admin-user')
            ->expectsQuestion('Name', 'Dealer Admin')
            ->expectsQuestion('Email', ' ADMIN@example.test ')
            ->expectsQuestion('Password', $password)
            ->expectsQuestion('Confirm password', $password)
            ->expectsOutput('Admin user created successfully.')
            ->doesntExpectOutput($password)
            ->assertSuccessful();

        $user = User::query()->sole();
        $this->assertSame('admin@example.test', $user->email);
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertInstanceOf(FilamentUser::class, $user);
        $this->assertTrue($user->canAccessPanel(Panel::make()->id('admin')));
        $this->assertTrue(auth()->attempt(['email' => $user->email, 'password' => $password]));
        config(['app.env' => 'production']);
        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_existing_email_is_never_updated_and_password_is_not_requested(): void
    {
        $existing = User::factory()->create(['email' => 'Existing@example.test', 'name' => 'Original']);
        $originalHash = $existing->password;
        $this->artisan('app:create-admin-user')
            ->expectsQuestion('Name', 'Changed')
            ->expectsQuestion('Email', 'existing@example.test')
            ->expectsOutput('That email already exists. No user or password was changed.')
            ->assertFailed();
        $this->assertDatabaseCount('users', 1);
        $this->assertSame('Original', $existing->fresh()->name);
        $this->assertSame($originalHash, $existing->fresh()->password);
    }

    public function test_invalid_identity_confirmation_and_password_policy_prevent_creation(): void
    {
        $this->artisan('app:create-admin-user')
            ->expectsQuestion('Name', '')
            ->expectsQuestion('Email', 'not-an-email')
            ->assertFailed();

        foreach ([['long-test-password', 'mismatch'], ['short', 'short']] as [$password, $confirmation]) {
            $this->artisan('app:create-admin-user')
                ->expectsQuestion('Name', 'Admin')
                ->expectsQuestion('Email', 'admin@example.test')
                ->expectsQuestion('Password', $password)
                ->expectsQuestion('Confirm password', $confirmation)
                ->doesntExpectOutput($password)
                ->assertFailed();
        }
        Password::defaults(fn () => Password::min(20));
        try {
            $this->artisan('app:create-admin-user')
                ->expectsQuestion('Name', 'Admin')
                ->expectsQuestion('Email', 'admin@example.test')
                ->expectsQuestion('Password', 'long-test-password')
                ->expectsQuestion('Confirm password', 'long-test-password')
                ->assertFailed();
        } finally {
            Password::defaults(fn () => Password::min(8));
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_noninteractive_execution_is_refused_and_no_password_option_exists(): void
    {
        $this->artisan('app:create-admin-user', ['--no-interaction' => true])
            ->expectsOutput('Admin creation requires an interactive terminal.')
            ->assertFailed();
        $command = $this->app->make(CreateAdminUserCommand::class);
        $this->assertFalse($command->getDefinition()->hasOption('password'));
        $this->assertDatabaseCount('users', 0);
    }
}
