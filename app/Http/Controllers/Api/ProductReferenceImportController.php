<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ProductReferenceImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class ProductReferenceImportController extends Controller
{
    /** Analyse le fichier et renvoie l'aperçu, sans rien enregistrer. */
    public function preview(Request $request, ProductReferenceImport $importer): JsonResponse
    {
        $file = $this->file($request);

        try {
            return response()->json($importer->analyze($file->getRealPath(), $file->getClientOriginalExtension()));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Enregistre les lignes valides : création des nouvelles références, mise à jour des temps de gamme. */
    public function store(Request $request, ProductReferenceImport $importer): JsonResponse
    {
        $file = $this->file($request);

        try {
            return response()->json($importer->commit($file->getRealPath(), $file->getClientOriginalExtension()));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function file(Request $request): UploadedFile
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:5120'],
        ]);

        return $request->file('file');
    }
}
