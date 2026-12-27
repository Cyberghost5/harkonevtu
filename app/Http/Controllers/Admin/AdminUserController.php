<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VirtualAccount;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\PayscribePaymentService;
use App\Services\VirtualAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with('wallet')
            ->where('is_admin', false)
            ->where('is_super_admin', false);

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%$s%")
                  ->orWhere('email', 'like', "%$s%")
                  ->orWhere('username', 'like', "%$s%")
                  ->orWhere('phone', 'like', "%$s%");
            });
        }

        if ($request->filled('type')) {
            $query->where('user_type', $request->type);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        // Sorting
        $sortBy    = $request->input('sort', 'joined');
        $direction = strtolower($request->input('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        switch ($sortBy) {
            case 'type':
                $query->orderBy('user_type', $direction)->orderBy('id', 'desc');
                break;
            case 'balance':
                $query->select('users.*')
                      ->leftJoin('wallets', 'wallets.user_id', '=', 'users.id')
                      ->orderBy('wallets.balance', $direction)
                      ->orderBy('users.id', 'desc');
                break;
            case 'status':
                $query->orderBy('is_active', $direction)->orderBy('id', 'desc');
                break;
            case 'user':
            case 'name':
                $query->orderBy('name', $direction)->orderBy('id', 'desc');
                break;
            case 'joined':
            case 'created_at':
            default:
                $query->orderBy('created_at', $direction)->orderBy('id', 'desc');
                break;
        }

        $users = $query->paginate(20)->withQueryString();

        return view('admin.users.index', compact('users', 'sortBy', 'direction'));
    }

    public function show(User $user)
    {
        if ($user->isSuperAdmin()) {
            abort(404);
        }

        $user->load(['wallet', 'virtualAccounts']);
        $transactions = $user->wallet?->transactions()->latest()->paginate(15);
        $serviceTransactions = $user->serviceTransactions()->latest()->take(10)->get();
        $loginLogs = $user->loginLogs()->latest()->paginate(10, ['*'], 'log_page');

        $activeTokensCount = $user->tokens()->count();
        $activeSessionsCount = Schema::hasTable('sessions')
            ? DB::table('sessions')->where('user_id', $user->id)->count()
            : 0;

        $activeProviders = VirtualAccount::getActiveProviders();

        return view('admin.users.show', compact(
            'user',
            'transactions',
            'serviceTransactions',
            'loginLogs',
            'activeTokensCount',
            'activeSessionsCount',
            'activeProviders'
        ));
    }

    public function create()
    {
        return view('admin.users.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:255'],
            'username'        => ['required', 'string', 'max:255', 'unique:users,username'],
            'email'           => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone'           => ['required', 'string', 'max:255', 'unique:users,phone'],
            'password'        => ['required', 'string', 'min:6'],
            'transaction_pin' => ['required', 'string', 'digits:4'],
            'user_type'       => ['required', Rule::in(['user', 'agent'])],
            'is_admin'        => ['sometimes', 'boolean'],
            'is_active'       => ['required', 'boolean'],
        ]);

        $validated['password'] = bcrypt($validated['password']);
        $validated['transaction_pin'] = bcrypt($validated['transaction_pin']);
        $validated['email_verified_at'] = now();
        $validated['phone_verified_at'] = now();
        if (!auth()->user()->hasPermission('admins.create')) {
            $validated['is_admin'] = false;
        } else {
            $validated['is_admin'] = !empty($validated['is_admin']);
        }
        $validated['is_super_admin'] = false;
        $validated['role'] = !empty($validated['is_admin']) ? 'admin' : ($validated['user_type'] === 'agent' ? 'agent' : 'user');

        DB::transaction(function () use ($validated) {
            $user = User::create($validated);
            $user->wallet()->create([
                'balance' => 0.00,
                'total_funded' => 0.00,
                'total_spent' => 0.00,
            ]);
        });

        return redirect()->route('admin.users.index')->with('success', 'User created successfully.');
    }

    public function edit(User $user)
    {
        if ($user->isSuperAdmin()) {
            abort(404);
        }

        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        if ($user->isSuperAdmin()) {
            abort(404);
        }

        $rules = [
            'name'            => ['sometimes', 'required', 'string', 'max:255'],
            'username'        => ['sometimes', 'required', 'string', 'max:255', Rule::unique('users')->ignore($user->id)],
            'email'           => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone'           => ['sometimes', 'required', 'string', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password'        => ['nullable', 'string', 'min:6'],
            'transaction_pin' => ['nullable', 'string', 'digits:4'],
            'user_type'       => ['sometimes', 'required', Rule::in(['user', 'agent'])],
            'is_active'       => ['sometimes', 'required', 'boolean'],
            'is_admin'        => ['sometimes', 'required', 'boolean'],
        ];

        $validated = $request->validate($rules);

        if (!empty($validated['password'])) {
            $validated['password'] = bcrypt($validated['password']);
        } else {
            unset($validated['password']);
        }

        if (!empty($validated['transaction_pin'])) {
            $validated['transaction_pin'] = bcrypt($validated['transaction_pin']);
        } else {
            unset($validated['transaction_pin']);
        }

        if (!auth()->user()->hasPermission('admins.update')) {
            unset($validated['is_admin']);
            unset($validated['is_super_admin']);
            unset($validated['role']);
        } else {
            unset($validated['is_super_admin']);
            if (array_key_exists('is_admin', $validated)) {
                $isAdmin = !empty($validated['is_admin']);
                $validated['is_admin'] = $isAdmin;
                $validated['role'] = $isAdmin ? 'admin' : (($validated['user_type'] ?? $user->user_type) === 'agent' ? 'agent' : 'user');
                if (!$isAdmin) {
                    $validated['role_id'] = null;
                }
            }
        }

        $user->update($validated);

        // If user was deactivated, revoke all active sessions immediately
        if (array_key_exists('is_active', $validated) && !$validated['is_active']) {
            $user->tokens()->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            $user->setRememberToken(null);
            $user->fcm_device_token = null;
            $user->save();
        }

        if ($request->has('_redirect_to_index')) {
            return redirect()->route('admin.users.index')->with('success', 'User updated successfully.');
        }

        return back()->with('success', 'User updated successfully.');
    }

    public function destroy(User $user)
    {
        if ($user->isSuperAdmin()) {
            abort(404);
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'User deleted successfully.');
    }

    public function adjustWallet(Request $request, User $user)
    {
        if ($user->isSuperAdmin()) {
            abort(404);
        }
        $validated = $request->validate([
            'type'        => ['required', Rule::in(['credit', 'debit'])],
            'amount'      => ['required', 'numeric', 'min:1', 'max:1000000'],
            'description' => ['required', 'string', 'max:255'],
        ]);

        $wallet = $user->wallet;
        if (!$wallet) {
            return back()->with('error', 'User has no wallet.');
        }

        $amount = (float) $validated['amount'];

        if ($validated['type'] === 'debit' && $wallet->balance < $amount) {
            return back()->with('error', 'Insufficient wallet balance for debit.');
        }

        DB::transaction(function () use ($wallet, $validated, $amount, $user) {
            $before = $wallet->balance;

            if ($validated['type'] === 'credit') {
                $wallet->increment('balance', $amount);
                $wallet->increment('total_funded', $amount);
            } else {
                $wallet->decrement('balance', $amount);
                $wallet->increment('total_spent', $amount);
            }

            $wallet->refresh();

            WalletTransaction::create([
                'user_id'        => $user->id,
                'wallet_id'      => $wallet->id,
                'type'           => $validated['type'],
                'amount'         => $amount,
                'balance_before' => $before,
                'balance_after'  => $wallet->balance,
                'description'    => '[Admin] ' . $validated['description'],
                'reference'      => 'ADM-' . strtoupper(uniqid()),
                'status'         => 'success',
            ]);
        });

        return back()->with('success', 'Wallet adjusted successfully.');
    }

    /**
     * Impersonate a user.
     */
    public function impersonate(User $user)
    {
        if ($user->isSuperAdmin()) {
            abort(404);
        }

        if (!auth()->user()->isAdmin()) {
            abort(403, 'Unauthorized.');
        }

        // Store current admin's ID in the session
        session(['impersonator_id' => auth()->id()]);

        // Login as target user
        auth()->login($user);

        return redirect()->route('dashboard')->with('success', 'You are now impersonating ' . $user->name);
    }

    /**
     * Stop impersonating and return to admin.
     */
    public function stopImpersonate()
    {
        $impersonatorId = session('impersonator_id');
        if (!$impersonatorId) {
            return redirect()->route('dashboard');
        }

        $admin = User::find($impersonatorId);
        if (!$admin || !$admin->isAdmin()) {
            session()->forget('impersonator_id');
            return redirect()->route('dashboard');
        }

        // Log back in as the admin
        auth()->login($admin);
        session()->forget('impersonator_id');

        return redirect()->route('admin.users.index')->with('success', 'Returned to Admin Panel.');
    }

    /**
     * Revoke all active sessions and API tokens for a user (log them out from all devices).
     */
    public function revokeSessions(User $user)
    {
        if ($user->isSuperAdmin()) {
            abort(404);
        }

        $tokenCount = $user->tokens()->count();
        $user->tokens()->delete();

        $sessionCount = 0;
        if (Schema::hasTable('sessions')) {
            $sessionCount = DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        $user->setRememberToken(null);
        $user->fcm_device_token = null;
        $user->save();

        return back()->with('success', "{$user->name} has been logged out from all devices ({$tokenCount} mobile token(s) revoked, {$sessionCount} web session(s) cleared).");
    }

    /**
     * Generate Dedicated Virtual Accounts for the user using their BVN.
     */
    public function generateDva(Request $request, User $user)
    {
        if ($user->isSuperAdmin()) {
            abort(404);
        }
        $request->merge(['bvn' => trim((string) $request->input('bvn', ''))]);

        $validated = $request->validate([
            'bvn'      => ['required', 'string', 'digits:11', new \App\Rules\ValidBvn()],
            'provider' => ['nullable', 'string', 'in:all,payscribe,paystack,monnify,flutterwave'],
        ]);

        $bvn = $validated['bvn'];
        $provider = $validated['provider'] ?? 'all';

        try {
            if ($provider === 'payscribe') {
                $data = PayscribePaymentService::generateVirtualAccounts($user, $bvn);
                $accountsList = $data['accounts'] ?? [];
                $created = [];

                foreach ($accountsList as $acc) {
                    $va = VirtualAccount::updateOrCreate(
                        [
                            'user_id'        => $user->id,
                            'provider'       => 'payscribe',
                            'account_number' => $acc['account_number'],
                        ],
                        [
                            'bank_name'    => $acc['bank_name'] ?? 'PayScribe Bank',
                            'bank_code'    => $acc['bank_code'] ?? null,
                            'account_name' => $acc['account_name'] ?? $user->name,
                            'metadata'     => $acc,
                        ]
                    );
                    $created[] = $va;
                }

                $result = [
                    'success'  => !empty($created),
                    'accounts' => $created,
                    'errors'   => empty($created) ? ['No accounts returned by PayScribe.'] : [],
                ];
            } else {
                $result = VirtualAccountService::generateDva($user, $bvn);
            }

            if (!empty($result['accounts'])) {
                if ($user->kyc_status !== 'verified') {
                    $user->update(['kyc_status' => 'verified']);
                }

                $summaryList = collect($result['accounts'])->map(function ($acc) {
                    $accObj = is_array($acc) ? (object) $acc : $acc;
                    return ($accObj->bank_name ?? 'Bank') . ' (' . ($accObj->account_number ?? '') . ')';
                })->implode(', ');

                return back()->with('success', "Dedicated Virtual Account(s) successfully generated: {$summaryList}");
            }

            $errMsg = !empty($result['errors']) ? implode(' | ', $result['errors']) : 'No virtual accounts could be generated. Check gateway settings.';
            return back()->with('error', $errMsg);

        } catch (\Throwable $e) {
            Log::error('Admin DVA generation error', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            return back()->with('error', 'Failed to generate DVA: ' . $e->getMessage());
        }
    }

    /**
     * Manually assign or link a Dedicated Virtual Account for the user.
     */
    public function assignVirtualAccount(Request $request, User $user)
    {
        if ($user->isSuperAdmin()) {
            abort(404);
        }

        $validated = $request->validate([
            'provider'       => ['required', 'string', 'max:50'],
            'bank_name'      => ['required', 'string', 'max:100'],
            'bank_code'      => ['nullable', 'string', 'max:50'],
            'account_number' => ['required', 'string', 'digits_between:9,12'],
            'account_name'   => ['required', 'string', 'max:150'],
        ]);

        $va = VirtualAccount::updateOrCreate(
            [
                'user_id'        => $user->id,
                'account_number' => $validated['account_number'],
            ],
            [
                'provider'     => strtolower($validated['provider']),
                'bank_name'    => $validated['bank_name'],
                'bank_code'    => $validated['bank_code'] ?? null,
                'account_name' => $validated['account_name'],
            ]
        );

        return back()->with('success', "Virtual Account ({$va->bank_name} - {$va->account_number}) saved successfully.");
    }

    /**
     * Delete / unlink a Virtual Account.
     */
    public function destroyVirtualAccount(User $user, VirtualAccount $virtualAccount)
    {
        if ($user->isSuperAdmin()) {
            abort(404);
        }
        if ($virtualAccount->user_id !== $user->id) {
            return back()->with('error', 'Unauthorized action.');
        }

        $acctNum = $virtualAccount->account_number;
        $bank = $virtualAccount->bank_name;
        $virtualAccount->delete();

        return back()->with('success', "Virtual account {$bank} ({$acctNum}) unlinked successfully.");
    }
}
