<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Switching user in a test is a new sign-in, so the session forgets the previous password mark. */
    public function be(Authenticatable $user, $guard = null)
    {
        $this->app['session']->forget(['staff_pw', 'student_pw']);

        return parent::be($user, $guard);
    }
}
