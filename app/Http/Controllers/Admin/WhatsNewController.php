<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\WhatsNew;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsNewController extends Controller
{
    /** Der Inhalt des Hinweisfensters. Wird erst vom Fenster selbst nachgeladen, damit keine Seite auf GitHub warten muss. */
    public function show(Request $request): JsonResponse
    {
        $notice = WhatsNew::noticeFor($request->user());

        if ($notice === null) {
            return response()->json(['ok' => false]);
        }

        return response()->json(['ok' => true] + WhatsNew::content($notice));
    }

    public function dismiss(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => 'required|in:installed,available']);

        WhatsNew::dismiss($request->user(), $data['kind']);

        return response()->json(['ok' => true]);
    }
}
