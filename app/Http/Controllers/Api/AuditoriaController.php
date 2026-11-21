<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListAuditoriasRequest;
use App\Http\Resources\AuditoriaResource;
use App\Models\Auditoria;
use Illuminate\Http\JsonResponse;

class AuditoriaController extends Controller
{
    public function index(ListAuditoriasRequest $request): JsonResponse
    {
        $auditorias = Auditoria::query()
            ->latest('fecha')
            ->latest('id')
            ->paginate($request->validated('per_page', 15))
            ->withQueryString();

        return response()->json([
            'success' => true,
            'data' => AuditoriaResource::collection($auditorias->getCollection()),
            'message' => 'Lista de auditorías',
            'meta' => [
                'current_page' => $auditorias->currentPage(),
                'per_page' => $auditorias->perPage(),
                'last_page' => $auditorias->lastPage(),
                'total' => $auditorias->total(),
            ],
            'links' => [
                'previous' => $auditorias->previousPageUrl(),
                'next' => $auditorias->nextPageUrl(),
            ],
        ]);
    }

    public function show(Auditoria $auditoria): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => new AuditoriaResource($auditoria),
            'message' => 'Auditoría obtenida',
        ]);
    }
}
