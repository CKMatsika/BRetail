<?php

namespace App\Http\Controllers;

use App\Models\TenantModule;
use App\Services\AiGuideService;
use Illuminate\Http\Request;

class AiGuideController extends Controller
{
    public function brief(Request $request, AiGuideService $guide)
    {
        $section = (string) $request->query('section', 'overview');

        return response()->json([
            'data' => $guide->pageBrief($section),
        ]);
    }

    public function ask(Request $request, AiGuideService $guide)
    {
        $data = $request->validate([
            'question' => 'required|string|max:500',
            'section' => 'nullable|string|max:80',
        ]);

        $enabled = TenantModule::where('enabled', true)->pluck('key')->all();

        return response()->json([
            'data' => $guide->ask(
                $data['question'],
                (string) ($data['section'] ?? 'overview'),
                $enabled,
            ),
        ]);
    }

    public function onboardingAsk(Request $request, AiGuideService $guide)
    {
        $data = $request->validate([
            'question' => 'required|string|max:400',
            'step' => 'nullable|integer|min:0|max:5',
            'industry' => 'nullable|string|max:80',
        ]);

        return response()->json([
            'data' => $guide->askOnboarding(
                $data['question'],
                (int) ($data['step'] ?? 0),
                $data['industry'] ?? null,
            ),
        ]);
    }
}
