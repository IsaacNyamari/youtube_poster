<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        // Fortify decides whether registration routes exist while the application boots.
        $_ENV['REGISTRATION_ENABLED'] = $_SERVER['REGISTRATION_ENABLED'] = 'true';

        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    protected function tearDown(): void
    {
        unset($_ENV['REGISTRATION_ENABLED'], $_SERVER['REGISTRATION_ENABLED']);

        parent::tearDown();
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'module' => 'bible',
        ]);

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('modules', absolute: false));

        $this->assertAuthenticated();

        $user = User::query()->where('email', 'test@example.com')->sole();
        $this->assertSame(['bible'], $user->allowedModules());
        $this->assertFalse($user->isApproved());
    }

    public function test_registration_needs_exactly_one_known_module(): void
    {
        foreach ([null, 'both', ['maths', 'bible']] as $module) {
            $this->post(route('register.store'), [
                'name' => 'John Doe',
                'email' => 'test@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'module' => $module,
            ])->assertSessionHasErrors('module');
        }

        $this->assertDatabaseEmpty('users');
    }
}
