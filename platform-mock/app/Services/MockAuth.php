<?php

namespace App\Services;

use Illuminate\Http\Request;

class MockAuth
{
    public function validate(Request $request): ?array
    {
        $applicationId = (string) $request->input('applicationId', '');
        $password = (string) $request->input('password', '');

        $expectedId = (string) env('PLATFORM_APPLICATION_ID', 'APP_000123');
        $expectedPassword = (string) env('PLATFORM_PASSWORD', 'secret_password');

        if ($applicationId !== $expectedId || $password !== $expectedPassword) {
            return [
                'version' => '1.0',
                'statusCode' => 'E1308',
                'statusDetail' => 'Authentication failed',
            ];
        }

        return null;
    }
}
