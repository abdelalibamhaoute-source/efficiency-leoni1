<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;

class UserSecurityTest extends TestCase
{
    public function test_password_is_hashed_before_being_stored_on_the_model(): void
    {
        $user = new User();
        $user->password = 'mot-de-passe-en-clair';

        $this->assertNotSame('mot-de-passe-en-clair', $user->password);
        $this->assertTrue(password_verify('mot-de-passe-en-clair', $user->password));
    }

    public function test_password_and_remember_token_are_hidden_from_serialization(): void
    {
        $user = (new User())->forceFill([
            'name' => 'Agent test',
            'email' => 'agent@leoni.test',
            'password' => 'mot-de-passe-en-clair',
            'remember_token' => 'jeton-de-session',
        ]);

        $serialized = $user->toArray();

        $this->assertArrayHasKey('email', $serialized);
        $this->assertArrayNotHasKey('password', $serialized);
        $this->assertArrayNotHasKey('remember_token', $serialized);
    }
}
