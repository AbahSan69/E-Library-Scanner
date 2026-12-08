<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    protected function routePrefix(): string
    {
        $roleId = (int) optional(auth()->user())->role_id;

        if ($roleId === 2) {
            return 'petugas';
        }
        if ($roleId === 3) {
            return 'auditor';
        }

        return 'admin';
    }
}
