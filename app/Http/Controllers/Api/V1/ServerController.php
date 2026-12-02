<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Auth\OidcVerifier;
use Illuminate\Http\JsonResponse;

class ServerController extends Controller
{
    /**
     * Describe the server so clients can verify the URL and offer a sign-in.
     *
     * The content locale is the language the household writes its recipes
     * in, independent of the language the interface is requested in.
     */
    public function __invoke(OidcVerifier $oidc): JsonResponse
    {
        return response()->json([
            'name' => config('app.name'),
            'content_locale' => config('app.content_locale'),
            'supported_locales' => config('app.supported_locales'),
            'auth_methods' => array_keys(array_filter([
                'password' => config('services.password_login'),
                'oidc' => $oidc->isConfigured(),
            ])),
            'oidc' => $oidc->isConfigured() ? [
                'issuer' => config('services.oidc.issuer'),
                'client_id' => config('services.oidc.client_id'),
                'name' => config('services.oidc.name') ?: null,
            ] : null,
        ]);
    }
}
