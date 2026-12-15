<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\ServiceTransaction;
use App\Models\WalletTransaction;
use App\Services\ExamPinA4PdfService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        $tab  = $request->input('tab', 'services'); // 'services' | 'wallet'

        // ── Service Transactions ──────────────────────────────────────────────
        $serviceQuery = ServiceTransaction::where('user_id', $user->id)->latest();

        if ($request->filled('service')) {
            $serviceQuery->where('service_type', $request->service);
        }
        if ($request->filled('date_from')) {
            $serviceQuery->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $serviceQuery->whereDate('created_at', '<=', $request->date_to);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $serviceQuery->where(function ($q) use ($s) {
                $q->where('reference', 'like', "%$s%")
                  ->orWhere('recipient', 'like', "%$s%")
                  ->orWhere('provider', 'like', "%$s%");
            });
        }

        // ── Wallet Transactions ───────────────────────────────────────────────
        // Collect refund references so we can exclude both the refund credit
        // and its paired orphaned debit from the wallet history.
        $refundedOriginalRefs = WalletTransaction::where('user_id', $user->id)
            ->where(function ($q) {
                $q->where('reference', 'like', 'REFUND_%')
                  ->orWhere('description', 'like', 'Refund%')
                  ->orWhereJsonContains('metadata->type', 'refund');
            })
            ->pluck('reference')
            ->map(fn ($r) => str_replace('REFUND_', '', $r))
            ->filter()
            ->values()
            ->all();

        $walletQuery = WalletTransaction::where('user_id', $user->id)
            ->where('reference', 'not like', 'REFUND_%')
            ->where('description', 'not like', 'Refund%')
            ->where(function ($q) {
                $q->whereNull('metadata->type')
                  ->orWhere('metadata->type', '!=', 'refund');
            })
            ->when($refundedOriginalRefs, fn ($q) =>
                $q->whereNotIn('reference', $refundedOriginalRefs)
            )
            ->latest();

        if ($request->filled('date_from')) {
            $walletQuery->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $walletQuery->whereDate('created_at', '<=', $request->date_to);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $walletQuery->where(function ($q) use ($s) {
                $q->where('reference', 'like', "%$s%")
                  ->orWhere('description', 'like', "%$s%");
            });
        }

        $transactions  = ($tab === 'wallet' ? $walletQuery : $serviceQuery)
                            ->paginate(20)
                            ->withQueryString();

        $serviceTxCount = ServiceTransaction::where('user_id', $user->id)->count();
        $walletTxCount  = WalletTransaction::where('user_id', $user->id)
                            ->where('reference', 'not like', 'REFUND_%')
                            ->where('description', 'not like', 'Refund%')
                            ->where(function ($q) {
                                $q->whereNull('metadata->type')
                                  ->orWhere('metadata->type', '!=', 'refund');
                            })
                            ->when($refundedOriginalRefs, fn ($q) =>
                                $q->whereNotIn('reference', $refundedOriginalRefs)
                            )->count();

        $serviceTypes = ServiceTransaction::where('user_id', $user->id)
            ->distinct()->pluck('service_type');

        return view('transactions.index', compact(
            'transactions',
            'serviceTypes',
            'tab',
            'serviceTxCount',
            'walletTxCount',
        ));
    }

    public function show(string $type, int $id): View
    {
        $user = auth()->user();

        if ($type === 'service') {
            $transaction = ServiceTransaction::with('walletTransaction')
                ->where('user_id', $user->id)
                ->findOrFail($id);

            $serviceTx = $transaction;
            $walletTx  = $transaction->walletTransaction;
        } else {
            $transaction = WalletTransaction::where('user_id', $user->id)
                ->findOrFail($id);

            $walletTx  = $transaction;
            $serviceTx = ServiceTransaction::where('user_id', $user->id)
                ->where(function ($q) use ($transaction) {
                    $q->where('wallet_transaction_id', $transaction->id)
                      ->orWhere('reference', $transaction->reference);
                })
                ->first();
        }

        $examPins = [];
        if ($serviceTx && $serviceTx->service_type === 'epin') {
            $examPins = ExamPinA4PdfService::extractNormalizedPins($serviceTx);
        }

        $apiData = $serviceTx ? ($serviceTx->api_response ?? []) : [];
        if (!is_array($apiData)) {
            $apiData = [];
        }

        $token = $apiData['token']
            ?? $apiData['purchased_code']
            ?? $apiData['purchased_token']
            ?? $apiData['Token']
            ?? $apiData['mainToken']
            ?? $apiData['creditToken']
            ?? null;
        $units = $apiData['units']
            ?? $apiData['meter_units']
            ?? $apiData['token_units']
            ?? null;
        $customerName = $apiData['customer_name'] ?? $apiData['customerName'] ?? null;
        $customerAddr = $apiData['customer_address'] ?? $apiData['address'] ?? null;
        $planName     = $apiData['plan'] ?? $apiData['plan_name'] ?? $apiData['exam_name'] ?? $apiData['exam_type'] ?? null;

        // Format platform WhatsApp number from Admin Settings
        $rawWhatsapp = (string) AppSetting::get('support_whatsapp', '');
        $waDigits    = preg_replace('/[^0-9]/', '', $rawWhatsapp);
        if (strlen($waDigits) === 11 && str_starts_with($waDigits, '0')) {
            $waDigits = '234' . substr($waDigits, 1);
        }

        $siteName = (string) AppSetting::get('site_name', config('app.name', 'VTU'));

        // Build detailed WhatsApp share message with credentials
        $lines = [
            "*{$siteName} Transaction Receipt*",
            'Status: ' . ucfirst((string) ($transaction->status ?? 'success')),
            'Amount: ₦' . number_format((float) $transaction->amount, 2),
            'Reference: ' . $transaction->reference,
        ];

        if ($serviceTx) {
            $lines[] = 'Service: ' . strtoupper((string) $serviceTx->service_type);
            if (!empty($serviceTx->provider)) {
                $lines[] = 'Provider: ' . strtoupper((string) $serviceTx->provider);
            }
            if (!empty($planName)) {
                $lines[] = 'Plan / Item: ' . $planName;
            }
            if (!empty($serviceTx->recipient)) {
                $lines[] = 'Recipient / Account: ' . $serviceTx->recipient;
            }
            if (!empty($customerName)) {
                $lines[] = 'Customer Name: ' . $customerName;
            }
            if (!empty($token)) {
                $lines[] = 'Token: ' . $token;
            }
            if (!empty($units)) {
                $lines[] = 'Units: ' . $units;
            }
            if (!empty($examPins)) {
                $lines[] = 'Exam PIN(s):';
                foreach ($examPins as $idx => $p) {
                    $pinLine = ($idx + 1) . '. PIN: ' . $p['pin'];
                    if (!empty($p['serial'])) {
                        $pinLine .= ' | S/N: ' . $p['serial'];
                    }
                    $lines[] = $pinLine;
                }
            }
        } elseif ($walletTx) {
            $lines[] = 'Type: Wallet ' . ucfirst((string) $walletTx->type);
            if (!empty($walletTx->description)) {
                $lines[] = 'Description: ' . $walletTx->description;
            }
        }

        $lines[] = 'Date: ' . $transaction->created_at->format('d M Y, h:i A');
        $whatsappMessage = implode("\n", $lines);
        $whatsappUrl = $waDigits !== ''
            ? 'https://wa.me/' . $waDigits . '?text=' . rawurlencode($whatsappMessage)
            : null;

        return view('transactions.show', compact(
            'type',
            'transaction',
            'serviceTx',
            'walletTx',
            'examPins',
            'apiData',
            'token',
            'units',
            'customerName',
            'customerAddr',
            'planName',
            'rawWhatsapp',
            'whatsappUrl',
            'whatsappMessage',
            'user'
        ));
    }
}
