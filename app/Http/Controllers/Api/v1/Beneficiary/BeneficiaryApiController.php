<?php

namespace App\Http\Controllers\Api\v1\Beneficiary;

use App\Http\Controllers\Controller;
use App\Models\Beneficiary;
use App\Models\ServiceTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BeneficiaryApiController extends Controller
{
    /**
     * Get saved beneficiaries and recent transaction numbers for suggestions (OPay style).
     */
    public function index(Request $request): JsonResponse
    {
        $user = auth()->user();
        $service = $request->query('service'); // 'airtime', 'data', or null for all

        // 1. Fetch explicitly saved beneficiaries
        $query = Beneficiary::where('user_id', $user->id);
        if ($service && in_array($service, ['airtime', 'data'])) {
            $query->whereIn('service_type', [$service, 'all']);
        }
        $savedBeneficiaries = $query->latest()->get();

        $savedPhones = $savedBeneficiaries->pluck('phone')->toArray();

        // 2. Fetch recent successful transaction recipients as dynamic suggestions
        $txQuery = ServiceTransaction::where('user_id', $user->id)
            ->where('status', 'success');

        if ($service && in_array($service, ['airtime', 'data'])) {
            $txQuery->where('service_type', $service);
        } else {
            $txQuery->whereIn('service_type', ['airtime', 'data']);
        }

        $recentTxs = $txQuery->select('recipient', 'provider', 'service_type', 'created_at')
            ->latest('id')
            ->take(20)
            ->get();

        // Deduplicate recent numbers not already in saved beneficiaries
        $recentSuggestions = [];
        $seenRecentPhones = [];

        foreach ($recentTxs as $tx) {
            $phone = $tx->recipient;
            if (empty($phone)) continue;

            if (!in_array($phone, $savedPhones) && !in_array($phone, $seenRecentPhones)) {
                $seenRecentPhones[] = $phone;
                $recentSuggestions[] = [
                    'id'           => null,
                    'phone'        => $phone,
                    'name'         => null,
                    'network'      => $tx->provider,
                    'service_type' => $tx->service_type,
                    'is_saved'     => false,
                    'last_used'    => $tx->created_at?->diffForHumans(),
                ];
            }
        }

        $savedFormatted = $savedBeneficiaries->map(function ($b) {
            return [
                'id'           => $b->id,
                'phone'        => $b->phone,
                'name'         => $b->name,
                'network'      => $b->network,
                'service_type' => $b->service_type,
                'is_saved'     => true,
                'last_used'    => $b->updated_at?->diffForHumans(),
            ];
        });

        // Combined: Saved beneficiaries first, followed by recent un-saved numbers
        $allSuggestions = $savedFormatted->concat($recentSuggestions)->values();

        return response()->json([
            'status'  => true,
            'message' => 'Beneficiaries retrieved successfully.',
            'data'    => $allSuggestions,
            'saved'   => $savedFormatted,
            'recent'  => $recentSuggestions,
        ]);
    }

    /**
     * Store or update a beneficiary.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'phone'        => ['required', 'string', 'min:10', 'max:20'],
            'service_type' => ['nullable', 'string', 'in:airtime,data,all'],
            'network'      => ['nullable', 'string', 'max:30'],
            'name'         => ['nullable', 'string', 'max:100'],
        ]);

        $user = auth()->user();
        $phone = preg_replace('/[^0-9]/', '', $request->phone);
        if (str_starts_with($phone, '2340')) {
            $phone = '0' . substr($phone, 4);
        } elseif (str_starts_with($phone, '0234')) {
            $phone = '0' . substr($phone, 4);
        } elseif (str_starts_with($phone, '234') && strlen($phone) >= 13) {
            $phone = '0' . substr($phone, 3);
        } elseif (strlen($phone) === 10 && !str_starts_with($phone, '0')) {
            $phone = '0' . $phone;
        }
        if (strlen($phone) > 11 && str_starts_with($phone, '0')) {
            $phone = substr($phone, 0, 11);
        }

        $serviceType = $request->input('service_type', 'airtime');
        $network = $request->input('network');
        $name = $request->input('name');

        $beneficiary = Beneficiary::updateOrCreate(
            [
                'user_id'      => $user->id,
                'service_type' => $serviceType,
                'phone'        => $phone,
            ],
            [
                'network' => $network,
                'name'    => $name,
            ]
        );

        return response()->json([
            'status'  => true,
            'message' => 'Beneficiary saved successfully.',
            'data'    => $beneficiary,
        ]);
    }

    /**
     * Remove a beneficiary.
     */
    public function destroy(int $id): JsonResponse
    {
        $user = auth()->user();
        $beneficiary = Beneficiary::where('user_id', $user->id)->findOrFail($id);
        $beneficiary->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Beneficiary removed successfully.',
        ]);
    }
}
