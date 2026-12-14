<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DriverNavigation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DriverSessionController extends Controller
{
    public function __construct(private DriverNavigation $navigation) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['gate_code' => ['required', 'string', 'max:100']]);

        return response()->json($this->navigation->open($data['gate_code']), 201);
    }

    public function show(Request $request, string $session): JsonResponse
    {
        return response()->json($this->navigation->describe($this->navigation->authorize($session, $request->bearerToken())));
    }

    public function confirm(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['node_code' => ['required', 'string', 'max:100']]);

        return response()->json($this->navigation->confirm($session, $request->bearerToken(), $data['node_code']));
    }

    public function destroy(Request $request, string $session): Response
    {
        $this->navigation->end($session, $request->bearerToken());

        return response()->noContent();
    }
}
