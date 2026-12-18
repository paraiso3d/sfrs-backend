<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    protected function redirectTo($request)
    {
        // API only: there is no login page to send people to. A missing or bad token
        // gets a 401 JSON reply from App\Exceptions\Handler::unauthenticated().
        return null;
    }
}
