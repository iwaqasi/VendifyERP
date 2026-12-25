<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Staff Attendance API backed by VendifyERP's Essentials HRM table (`essentials_attendances`).
 * Bridges Vendify Retail OS clock-in/clock-out directly into the ERP HRM ledger.
 */
class AttendanceController extends BaseApiController
{
    /**
     * GET /api/v1/attendance
     */
    public function index(Request $request): JsonResponse
    {
        $businessId = $this->getBusinessId($request);
        $limit = min(max((int) $request->input('limit', 100), 1), 500);

        $query = DB::table('essentials_attendances as ea')
            ->join('users as u', 'ea.user_id', '=', 'u.id')
            ->where('ea.business_id', $businessId)
            ->orderByDesc('ea.clock_in_time')
            ->limit($limit);

        if ($userId = $request->input('user_id')) {
            $query->where('ea.user_id', (int) $userId);
        }
        if ($startDate = $request->input('start_date')) {
            $query->whereDate('ea.clock_in_time', '>=', $startDate);
        }
        if ($endDate = $request->input('end_date')) {
            $query->whereDate('ea.clock_in_time', '<=', $endDate);
        }

        $rows = $query->get([
            'ea.id',
            'ea.user_id',
            'u.first_name',
            'u.last_name',
            'u.username',
            'ea.clock_in_time',
            'ea.clock_out_time',
            'ea.clock_in_note',
            'ea.clock_out_note',
            'ea.clock_in_location',
            'ea.clock_out_location',
            'ea.ip_address',
        ]);

        return $this->successResponse(['records' => $rows]);
    }

    /**
     * POST /api/v1/attendance/clock-in
     */
    public function clockIn(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'nullable|integer',
            'clock_in_time' => 'nullable|date',
            'clock_in_note' => 'nullable|string|max:500',
            'clock_in_location' => 'nullable|string|max:255',
        ]);

        $businessId = $this->getBusinessId($request);
        $targetUserId = (int) ($request->input('user_id') ?: $request->user()->id);

        // Verify target user belongs to the authenticated business (fail-closed IDOR check)
        $userBelongs = DB::table('users')
            ->where('id', $targetUserId)
            ->where('business_id', $businessId)
            ->exists();
        if (! $userBelongs) {
            return $this->errorResponse('Staff user not found for this business.', 422);
        }

        // Prevent duplicate open clock-in
        $open = DB::table('essentials_attendances')
            ->where('business_id', $businessId)
            ->where('user_id', $targetUserId)
            ->whereNull('clock_out_time')
            ->orderByDesc('clock_in_time')
            ->first();

        if ($open) {
            return $this->successResponse($open, 'Already clocked in');
        }

        $now = now();
        $id = DB::table('essentials_attendances')->insertGetId([
            'user_id' => $targetUserId,
            'business_id' => $businessId,
            'clock_in_time' => $request->input('clock_in_time') ?: $now,
            'clock_in_note' => $request->input('clock_in_note'),
            'clock_in_location' => $request->input('clock_in_location'),
            'ip_address' => $request->ip(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $record = DB::table('essentials_attendances')->where('id', $id)->first();

        return $this->successResponse($record, 'Clocked in successfully', 201);
    }

    /**
     * POST /api/v1/attendance/clock-out
     */
    public function clockOut(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'nullable|integer',
            'attendance_id' => 'nullable|integer',
            'clock_out_time' => 'nullable|date',
            'clock_out_note' => 'nullable|string|max:500',
            'clock_out_location' => 'nullable|string|max:255',
        ]);

        $businessId = $this->getBusinessId($request);
        $targetUserId = (int) ($request->input('user_id') ?: $request->user()->id);

        $query = DB::table('essentials_attendances')
            ->where('business_id', $businessId)
            ->where('user_id', $targetUserId)
            ->whereNull('clock_out_time');

        if ($attId = $request->input('attendance_id')) {
            $query->where('id', (int) $attId);
        }

        $open = $query->orderByDesc('clock_in_time')->first();
        if (! $open) {
            return $this->errorResponse('No active clock-in session found.', 404);
        }

        $now = now();
        DB::table('essentials_attendances')
            ->where('id', $open->id)
            ->update([
                'clock_out_time' => $request->input('clock_out_time') ?: $now,
                'clock_out_note' => $request->input('clock_out_note'),
                'clock_out_location' => $request->input('clock_out_location'),
                'updated_at' => $now,
            ]);

        $updated = DB::table('essentials_attendances')->where('id', $open->id)->first();

        return $this->successResponse($updated, 'Clocked out successfully');
    }
}
