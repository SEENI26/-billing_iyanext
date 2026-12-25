<?php

namespace Tests;

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Requests come from the business app, which is what turns cookie sign-in on.
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    /** Another person signs in, on a browser of their own. */
    public function switchTo(User $person): static
    {
        $this->flushSession();

        return $this->actingAs($person);
    }
}
