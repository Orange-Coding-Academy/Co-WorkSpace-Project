<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Services\AI\WorkspaceAIService;
use Illuminate\Http\Request;

class WorkspaceAIController extends Controller
{
     protected WorkspaceAIService $workspaceAIService;

    public function __construct(WorkspaceAIService $workspaceAIService)
    {
        $this->workspaceAIService = $workspaceAIService;
    }

    /**
     * Show the AI assistant page.
     */
    public function index()
    {
        // The equipment options are the real facility names used by the rooms,
        // so what the member picks always matches the room data.
        $facilities = Room::query()
            ->where('is_active', true)
            ->whereHas('workspace', fn ($q) => $q
                ->where('is_active', true)
                ->where('approval_status', 'approved'))
            ->pluck('facilities')
            ->flatten()
            ->filter(fn ($item) => is_string($item) && trim($item) !== '')
            ->map(fn ($item) => trim($item))
            ->unique(fn ($item) => mb_strtolower($item))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return view('member.workspace-ai', compact('facilities'));
    }

    /**
     * Generate room recommendations.
     */
    public function recommend(Request $request)
    {
        $validated = $request->validate([
            'attendees' => 'required|integer|min:1|max:100',

            'budget' => 'required|numeric|min:0.01',

            'equipment' => 'nullable|array',

            'equipment.*' => 'string|max:100',
        ]);

        $attendees = (int) $validated['attendees'];

        $budget = (float) $validated['budget'];

        $equipment = $validated['equipment'] ?? [];

        $result = $this->workspaceAIService->recommendRooms(
            $attendees,
            $equipment,
            $budget
        );

        return response()->json([
            'success' => true,
            'answer' => $result['answer'],
            'rooms' => $result['rooms'],
        ]);
    }
}
