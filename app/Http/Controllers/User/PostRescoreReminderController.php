<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\PostRescoreReminderService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PostRescoreReminderController extends Controller
{
    protected PostRescoreReminderService $reminderService;

    public function __construct(PostRescoreReminderService $reminderService)
    {
        $this->reminderService = $reminderService;
    }

    public function show(int $id): JsonResponse
    {
        try {
            $data = $this->reminderService->getForUserPost(Auth::user(), $id);

            return response()->json([
                'message' => 'Reminder fetched successfully',
                'data' => $data,
            ], 200);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: 500);
        }
    }

    public function store(Request $request, int $id): JsonResponse
    {
        try {
            $input = $this->validatedInput($request);
            $data = $this->reminderService->create(Auth::user(), $id, $input);

            return response()->json([
                'message' => 'Reminder created successfully',
                'data' => $data,
            ], 200);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $input = $this->validatedInput($request);
            $data = $this->reminderService->update(Auth::user(), $id, $input);

            return response()->json([
                'message' => 'Reminder updated successfully',
                'data' => $data,
            ], 200);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: 500);
        }
    }

    public function turnOn(int $id): JsonResponse
    {
        try {
            $data = $this->reminderService->turnOn(Auth::user(), $id);

            return response()->json([
                'message' => 'Reminder turned on successfully',
                'data' => $data,
            ], 200);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: 500);
        }
    }

    public function turnOff(int $id): JsonResponse
    {
        try {
            $data = $this->reminderService->turnOff(Auth::user(), $id);

            return response()->json([
                'message' => 'Reminder turned off successfully',
                'data' => $data,
            ], 200);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: 500);
        }
    }

    public function preview(Request $request, int $id): JsonResponse
    {
        try {
            $input = $this->validatedInput($request);
            $data = $this->reminderService->preview(Auth::user(), $id, $input);

            return response()->json([
                'message' => 'Reminder preview generated successfully',
                'data' => $data,
            ], 200);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: 500);
        }
    }

    /**
     * @throws Exception
     */
    protected function validatedInput(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'frequency' => 'nullable|in:weekly,biweekly,monthly',
            'growth_start_month' => 'nullable|integer|min:1|max:12',
            'growth_end_month' => 'nullable|integer|min:1|max:12',
            'hard_antler_month' => 'nullable|integer|min:1|max:12',
            'hard_antler_day' => 'nullable|integer|min:1|max:31',
        ]);

        if ($validator->fails()) {
            throw new Exception($validator->errors()->first(), 422);
        }

        return array_filter(
            $validator->validated(),
            fn ($value) => $value !== null && $value !== ''
        );
    }
}
