<?php

namespace App\Services;

use App\Models\AirtimeToCashRequest;
use App\Models\ApiLog;
use App\Models\AppSetting;
use App\Models\BankAccount;
use App\Models\BettingPlatform;
use App\Models\BulkSmsCampaign;
use App\Models\CablePlan;
use App\Models\CableProvider;
use App\Models\Coupon;
use App\Models\DataPlan;
use App\Models\ElectricityDisco;
use App\Models\EmailCampaign;
use App\Models\ExamPinType;
use App\Models\FundingRequest;
use App\Models\NetworkAirtime;
use App\Models\PrintedVoucher;
use App\Models\PushNotification;
use App\Models\ServiceTransaction;
use App\Models\User;
use App\Models\UserLoginLog;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class GeminiSystemToolsService
{
    private const BLOCKED_SQL_TABLES = [
        'password_reset_tokens',
        'personal_access_tokens',
        'sessions',
        'jobs',
        'failed_jobs',
        'cache',
        'cache_locks',
    ];

    private const SENSITIVE_COLUMNS = [
        'password',
        'transaction_pin',
        'remember_token',
        'fcm_device_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    private const SECRET_KEY_PATTERN = '/(key|secret|password|token|pin|encryption|hash|private|credential|webhook)/i';

    /**
     * Tool declarations sent to the Gemini Interactions API.
     */
    public function declarations(): array
    {
        return [
            [
                'type'        => 'function',
                'name'        => 'get_platform_summary',
                'description' => 'Get platform-wide KPIs: revenue, transaction counts by service/status, user & agent counts, total wallet balances, pending funding requests, pending airtime-to-cash requests, and today/period breakdowns.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'period' => [
                            'type'        => 'string',
                            'enum'        => ['today', '7d', '30d', 'all'],
                            'description' => 'Time window for breakdown metrics (default: today).',
                        ],
                    ],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'search_users',
                'description' => 'Search and filter users, agents, and admins by keyword (name, username, email, phone, referral code), user_type, kyc_status, is_active, or is_admin, returning safe profile & wallet balances.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'query'      => ['type' => 'string', 'description' => 'Name, username, email, phone, or referral_code substring'],
                        'user_type'  => ['type' => 'string', 'description' => 'Filter by user_type (e.g. user, agent, normal)'],
                        'kyc_status' => ['type' => 'string', 'description' => 'Filter by kyc_status (e.g. verified, pending, unverified)'],
                        'is_active'  => ['type' => 'boolean', 'description' => 'Filter active/inactive users'],
                        'is_admin'   => ['type' => 'boolean', 'description' => 'Filter staff admin users'],
                        'sort_by'    => ['type' => 'string', 'enum' => ['latest', 'balance_desc', 'spent_desc', 'funded_desc'], 'description' => 'Sort order'],
                        'limit'      => ['type' => 'integer', 'description' => 'Max results (1-50, default 15)'],
                    ],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'get_user_details',
                'description' => 'Inspect full read-only account details for a specific user by user_id, username, email, or phone: profile, wallet, virtual accounts, recent service & wallet transactions, funding requests, and recent login logs.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'identifier' => ['type' => 'string', 'description' => 'User ID, email, username, or phone number'],
                    ],
                    'required' => ['identifier'],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'search_service_transactions',
                'description' => 'Search VTU bill/service transactions (airtime, data, cable, electricity, epin, betting, etc.) with filters and aggregate totals.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'service_type' => ['type' => 'string', 'description' => 'e.g. airtime, data, cable, electricity, epin, betting'],
                        'provider'     => ['type' => 'string', 'description' => 'Network, disco, exam slug, or gateway provider'],
                        'status'       => ['type' => 'string', 'description' => 'success, failed, pending, refunded'],
                        'reference'    => ['type' => 'string', 'description' => 'Transaction reference or api_reference'],
                        'recipient'    => ['type' => 'string', 'description' => 'Phone, meter number, smartcard, or customer recipient'],
                        'user_id'      => ['type' => 'integer', 'description' => 'Filter by user ID'],
                        'date_from'    => ['type' => 'string', 'description' => 'Start date (YYYY-MM-DD)'],
                        'date_to'      => ['type' => 'string', 'description' => 'End date (YYYY-MM-DD)'],
                        'min_amount'   => ['type' => 'number', 'description' => 'Minimum amount'],
                        'max_amount'   => ['type' => 'number', 'description' => 'Maximum amount'],
                        'limit'        => ['type' => 'integer', 'description' => 'Max rows to return (1-50, default 20)'],
                    ],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'search_wallet_transactions',
                'description' => 'Search wallet ledger credit/debit transactions with optional filters and totals.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'type'      => ['type' => 'string', 'enum' => ['credit', 'debit'], 'description' => 'Credit or debit'],
                        'status'    => ['type' => 'string', 'description' => 'Transaction status'],
                        'reference' => ['type' => 'string', 'description' => 'Reference substring'],
                        'keyword'   => ['type' => 'string', 'description' => 'Description keyword'],
                        'user_id'   => ['type' => 'integer', 'description' => 'Filter by user ID'],
                        'date_from' => ['type' => 'string', 'description' => 'Start date (YYYY-MM-DD)'],
                        'date_to'   => ['type' => 'string', 'description' => 'End date (YYYY-MM-DD)'],
                        'limit'     => ['type' => 'integer', 'description' => 'Max rows (1-50, default 20)'],
                    ],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'query_funding_and_a2c',
                'description' => 'Query manual bank funding requests and airtime-to-cash conversion requests by status, user, network, or date.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'kind'      => ['type' => 'string', 'enum' => ['funding', 'airtime_to_cash', 'both'], 'description' => 'Which request table(s) to query'],
                        'status'    => ['type' => 'string', 'description' => 'pending, approved, rejected, completed'],
                        'user_id'   => ['type' => 'integer', 'description' => 'Filter by user ID'],
                        'date_from' => ['type' => 'string', 'description' => 'Start date (YYYY-MM-DD)'],
                        'date_to'   => ['type' => 'string', 'description' => 'End date (YYYY-MM-DD)'],
                        'limit'     => ['type' => 'integer', 'description' => 'Max rows per type (1-40, default 20)'],
                    ],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'query_api_logs',
                'description' => 'Query external provider API request/response logs and aggregate success/error rates and latency per provider.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'service'     => ['type' => 'string', 'description' => 'e.g. airtime, data, epin, electricity, cable, webhook'],
                        'provider'    => ['type' => 'string', 'description' => 'e.g. vtpass, payscribe, easyaccess, clubkonnect, smeplug, mtn_ers'],
                        'channel'     => ['type' => 'string', 'description' => 'web, mobile, or webhook'],
                        'success'     => ['type' => 'boolean', 'description' => 'Filter by true/false success flag'],
                        'http_status' => ['type' => 'integer', 'description' => 'HTTP status code filter'],
                        'reference'   => ['type' => 'string', 'description' => 'Reference match'],
                        'date_from'   => ['type' => 'string', 'description' => 'Start date (YYYY-MM-DD)'],
                        'date_to'     => ['type' => 'string', 'description' => 'End date (YYYY-MM-DD)'],
                        'limit'       => ['type' => 'integer', 'description' => 'Max log rows (1-30, default 15)'],
                    ],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'query_catalog_and_pricing',
                'description' => 'Inspect active/inactive plans, prices, provider mappings, coupons, and bank accounts across data_plans, cable, electricity, epins, airtime, betting, coupons, and bank_accounts.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'module'      => [
                            'type'        => 'string',
                            'enum'        => ['data_plans', 'cable', 'electricity', 'epins', 'airtime', 'betting', 'coupons', 'bank_accounts', 'all_summary'],
                            'description' => 'Catalog module to inspect',
                        ],
                        'network_key' => ['type' => 'string', 'description' => 'Optional filter for data_plans (mtn, airtel, glo, etisalat)'],
                        'data_type'   => ['type' => 'string', 'description' => 'Optional filter for data_plans (sme, gifting, cg, awoof)'],
                        'only_active' => ['type' => 'boolean', 'description' => 'Filter only active/enabled items'],
                        'limit'       => ['type' => 'integer', 'description' => 'Max rows returned (default 50)'],
                    ],
                    'required' => ['module'],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'query_communications_and_logs',
                'description' => 'Inspect bulk SMS campaigns, email campaigns, push notifications, printed vouchers, or user login logs.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'module'    => ['type' => 'string', 'enum' => ['bulksms', 'emails', 'push_notifications', 'printed_vouchers', 'login_logs']],
                        'status'    => ['type' => 'string', 'description' => 'Optional status filter'],
                        'user_id'   => ['type' => 'integer', 'description' => 'Optional user ID filter'],
                        'date_from' => ['type' => 'string', 'description' => 'Start date (YYYY-MM-DD)'],
                        'date_to'   => ['type' => 'string', 'description' => 'End date (YYYY-MM-DD)'],
                        'limit'     => ['type' => 'integer', 'description' => 'Max rows (1-40, default 20)'],
                    ],
                    'required' => ['module'],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'get_system_config_summary',
                'description' => 'Read non-secret system settings: site name, enabled/disabled services, API routing selections per service/network/exam-pin, active payment/KYC gateways, daily spending limits, referral settings, and mobile app version/maintenance flags (secrets and keys are automatically excluded).',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'prefix' => ['type' => 'string', 'description' => 'Optional key prefix filter (e.g. service_, data_api_, epins_api, airtime_, app_)'],
                    ],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'list_database_schema',
                'description' => 'List database tables and their queryable columns so you can write accurate read-only SQL queries when specialized tools are not enough.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'table' => ['type' => 'string', 'description' => 'Optional specific table name to inspect its columns; omit to list all tables.'],
                    ],
                ],
            ],
            [
                'type'        => 'function',
                'name'        => 'run_readonly_database_query',
                'description' => 'Execute a strictly read-only SQL SELECT query for custom aggregations, joins, cohorts, or questions not covered by the other tools. Single SELECT/WITH statement only; secret columns and API keys are automatically blocked/redacted.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'sql' => ['type' => 'string', 'description' => 'A single read-only SELECT (or WITH ... SELECT) query. Include a LIMIT (capped at 100).'],
                    ],
                    'required' => ['sql'],
                ],
            ],
        ];
    }

    /**
     * Execute a named read-only system tool with arguments.
     */
    public function execute(string $name, array $args): array
    {
        try {
            return match ($name) {
                'get_platform_summary'          => $this->getPlatformSummary($args),
                'search_users'                  => $this->searchUsers($args),
                'get_user_details'              => $this->getUserDetails($args),
                'search_service_transactions'   => $this->searchServiceTransactions($args),
                'search_wallet_transactions'    => $this->searchWalletTransactions($args),
                'query_funding_and_a2c'         => $this->queryFundingAndA2c($args),
                'query_api_logs'                => $this->queryApiLogs($args),
                'query_catalog_and_pricing'     => $this->queryCatalogAndPricing($args),
                'query_communications_and_logs' => $this->queryCommunicationsAndLogs($args),
                'get_system_config_summary'     => $this->getSystemConfigSummary($args),
                'list_database_schema'          => $this->listDatabaseSchema($args),
                'run_readonly_database_query'   => $this->runReadonlyDatabaseQuery($args),
                default                         => ['error' => "Unknown tool: {$name}"],
            };
        } catch (\Throwable $e) {
            Log::warning('Gemini tool execution error', ['tool' => $name, 'error' => $e->getMessage()]);
            return ['error' => "Tool '{$name}' failed: " . $e->getMessage()];
        }
    }

    private function getPlatformSummary(array $args): array
    {
        $period = $args['period'] ?? 'today';
        $since = match ($period) {
            'today' => now()->startOfDay(),
            '7d'    => now()->subDays(7)->startOfDay(),
            '30d'   => now()->subDays(30)->startOfDay(),
            default => null,
        };

        $txBase = ServiceTransaction::query();
        $periodTx = $since ? (clone $txBase)->where('created_at', '>=', $since) : clone $txBase;

        $byService = (clone $periodTx)
            ->select(
                'service_type',
                DB::raw("SUM(CASE WHEN status = 'success' THEN amount ELSE 0 END) as success_amount"),
                DB::raw("SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) as success_count"),
                DB::raw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count"),
                DB::raw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count")
            )
            ->groupBy('service_type')
            ->get()
            ->toArray();

        $walletCredits = WalletTransaction::where('type', 'credit')->where('status', 'success');
        if ($since) {
            $walletCredits->where('created_at', '>=', $since);
        }

        return [
            'period' => $period,
            'users'  => [
                'total_customers'    => User::where('is_admin', false)->where('is_super_admin', false)->count(),
                'regular_users'      => User::where('is_admin', false)->where('user_type', '!=', 'agent')->count(),
                'agents'             => User::where('user_type', 'agent')->count(),
                'staff_admins'       => User::where('is_admin', true)->where('is_super_admin', false)->count(),
                'super_admins'       => User::where('is_super_admin', true)->count(),
                'active_customers'   => User::where('is_admin', false)->where('is_active', true)->count(),
                'kyc_verified'       => User::where('kyc_status', 'verified')->count(),
                'new_users_in_period' => $since ? User::where('created_at', '>=', $since)->count() : User::count(),
            ],
            'wallets' => [
                'total_customer_balance' => round((float) Wallet::whereHas('user', fn ($q) => $q->where('is_admin', false)->where('is_super_admin', false))->sum('balance'), 2),
                'total_referral_balance' => round((float) Wallet::sum('referral_balance'), 2),
                'all_time_total_funded'  => round((float) Wallet::sum('total_funded'), 2),
                'all_time_total_spent'   => round((float) Wallet::sum('total_spent'), 2),
                'wallet_credits_in_period' => round((float) $walletCredits->sum('amount'), 2),
            ],
            'transactions' => [
                'all_time_success_revenue' => round((float) ServiceTransaction::where('status', 'success')->sum('amount'), 2),
                'period_success_revenue'   => round((float) (clone $periodTx)->where('status', 'success')->sum('amount'), 2),
                'period_total_count'       => (clone $periodTx)->count(),
                'period_success_count'     => (clone $periodTx)->where('status', 'success')->count(),
                'period_failed_count'      => (clone $periodTx)->where('status', 'failed')->count(),
                'period_pending_count'     => (clone $periodTx)->where('status', 'pending')->count(),
                'by_service'               => $byService,
            ],
            'pending_queues' => [
                'pending_manual_funding_count'  => FundingRequest::where('status', 'pending')->count(),
                'pending_manual_funding_amount' => round((float) FundingRequest::where('status', 'pending')->sum('amount'), 2),
                'pending_airtime_to_cash_count' => AirtimeToCashRequest::where('status', 'pending')->count(),
            ],
        ];
    }

    private function searchUsers(array $args): array
    {
        $limit = min(max((int) ($args['limit'] ?? 15), 1), 50);
        $q = User::query()->with('wallet:id,user_id,balance,total_funded,total_spent,referral_balance');

        if (!empty($args['query'])) {
            $term = trim((string) $args['query']);
            $q->where(function ($sub) use ($term) {
                $sub->where('name', 'like', "%{$term}%")
                    ->orWhere('username', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('referral_code', 'like', "%{$term}%");
            });
        }

        if (!empty($args['user_type'])) {
            $q->where('user_type', $args['user_type']);
        }
        if (!empty($args['kyc_status'])) {
            $q->where('kyc_status', $args['kyc_status']);
        }
        if (array_key_exists('is_active', $args)) {
            $q->where('is_active', (bool) $args['is_active']);
        }
        if (array_key_exists('is_admin', $args)) {
            $q->where('is_admin', (bool) $args['is_admin']);
        }

        $sortBy = $args['sort_by'] ?? 'latest';
        if (in_array($sortBy, ['balance_desc', 'spent_desc', 'funded_desc'], true)) {
            $col = match ($sortBy) {
                'balance_desc' => 'wallets.balance',
                'spent_desc'   => 'wallets.total_spent',
                'funded_desc'  => 'wallets.total_funded',
            };
            $q->leftJoin('wallets', 'wallets.user_id', '=', 'users.id')
                ->select('users.*')
                ->orderByDesc($col);
        } else {
            $q->latest('users.id');
        }

        $users = $q->limit($limit)->get();

        return [
            'count' => $users->count(),
            'users' => $users->map(fn (User $u) => [
                'id'               => $u->id,
                'name'             => $u->name,
                'username'         => $u->username,
                'email'            => $u->email,
                'phone'            => $u->phone,
                'user_type'        => $u->user_type,
                'role'             => $u->roleName(),
                'is_admin'         => (bool) $u->is_admin,
                'is_super_admin'   => (bool) $u->is_super_admin,
                'is_active'        => (bool) $u->is_active,
                'kyc_status'       => $u->kyc_status,
                'referral_code'    => $u->referral_code,
                'wallet_balance'   => (float) ($u->wallet->balance ?? 0),
                'total_funded'     => (float) ($u->wallet->total_funded ?? 0),
                'total_spent'      => (float) ($u->wallet->total_spent ?? 0),
                'referral_balance' => (float) ($u->wallet->referral_balance ?? 0),
                'created_at'       => optional($u->created_at)->toDateTimeString(),
            ])->values()->toArray(),
        ];
    }

    private function getUserDetails(array $args): array
    {
        $identifier = trim((string) ($args['identifier'] ?? ''));
        $user = is_numeric($identifier)
            ? User::with(['wallet', 'virtualAccounts', 'assignedRole'])->find((int) $identifier)
            : User::with(['wallet', 'virtualAccounts', 'assignedRole'])
                ->where('email', $identifier)
                ->orWhere('username', $identifier)
                ->orWhere('phone', $identifier)
                ->first();

        if (!$user) {
            return ['found' => false, 'message' => "No user found matching '{$identifier}'."];
        }

        return [
            'found'   => true,
            'profile' => [
                'id'                => $user->id,
                'name'              => $user->name,
                'username'          => $user->username,
                'email'             => $user->email,
                'phone'             => $user->phone,
                'user_type'         => $user->user_type,
                'role'              => $user->roleName(),
                'is_active'         => (bool) $user->is_active,
                'kyc_status'        => $user->kyc_status,
                'email_verified_at' => optional($user->email_verified_at)->toDateTimeString(),
                'phone_verified_at' => optional($user->phone_verified_at)->toDateTimeString(),
                'referral_code'     => $user->referral_code,
                'referred_count'    => $user->referral_code ? User::where('referred_by', $user->referral_code)->count() : 0,
                'created_at'        => optional($user->created_at)->toDateTimeString(),
            ],
            'wallet' => [
                'balance'          => (float) ($user->wallet->balance ?? 0),
                'total_funded'     => (float) ($user->wallet->total_funded ?? 0),
                'total_spent'      => (float) ($user->wallet->total_spent ?? 0),
                'referral_balance' => (float) ($user->wallet->referral_balance ?? 0),
            ],
            'virtual_accounts' => $user->virtualAccounts->map(fn ($va) => [
                'provider'       => $va->provider,
                'bank_name'      => $va->bank_name,
                'account_number' => $va->account_number,
                'account_name'   => $va->account_name,
            ])->toArray(),
            'recent_service_transactions' => ServiceTransaction::where('user_id', $user->id)
                ->latest()->limit(10)->get(['id', 'reference', 'service_type', 'provider', 'recipient', 'amount', 'status', 'created_at'])->toArray(),
            'recent_wallet_transactions' => WalletTransaction::where('user_id', $user->id)
                ->latest()->limit(10)->get(['id', 'reference', 'type', 'amount', 'balance_before', 'balance_after', 'description', 'status', 'created_at'])->toArray(),
            'recent_funding_requests' => FundingRequest::where('user_id', $user->id)
                ->latest()->limit(5)->get(['id', 'amount', 'bank_reference', 'status', 'created_at'])->toArray(),
            'recent_login_logs' => UserLoginLog::where('user_id', $user->id)
                ->latest()->limit(5)->get(['channel', 'ip_address', 'device_type', 'browser', 'status', 'failure_reason', 'created_at'])->toArray(),
        ];
    }

    private function searchServiceTransactions(array $args): array
    {
        $limit = min(max((int) ($args['limit'] ?? 20), 1), 50);
        $q = ServiceTransaction::query()->with('user:id,name,username,email');

        if (!empty($args['service_type'])) {
            $q->where('service_type', $args['service_type']);
        }
        if (!empty($args['provider'])) {
            $q->where('provider', 'like', '%' . $args['provider'] . '%');
        }
        if (!empty($args['status'])) {
            $q->where('status', $args['status']);
        }
        if (!empty($args['reference'])) {
            $ref = trim((string) $args['reference']);
            $q->where(function ($sub) use ($ref) {
                $sub->where('reference', 'like', "%{$ref}%")
                    ->orWhere('api_reference', 'like', "%{$ref}%");
            });
        }
        if (!empty($args['recipient'])) {
            $q->where('recipient', 'like', '%' . $args['recipient'] . '%');
        }
        if (!empty($args['user_id'])) {
            $q->where('user_id', (int) $args['user_id']);
        }
        $this->applyDateRange($q, $args);
        if (isset($args['min_amount'])) {
            $q->where('amount', '>=', (float) $args['min_amount']);
        }
        if (isset($args['max_amount'])) {
            $q->where('amount', '<=', (float) $args['max_amount']);
        }

        $totalCount = (clone $q)->count();
        $totalAmount = (float) (clone $q)->sum('amount');
        $rows = $q->latest()->limit($limit)->get();

        return [
            'matching_count'  => $totalCount,
            'matching_amount' => round($totalAmount, 2),
            'transactions'    => $rows->map(fn (ServiceTransaction $tx) => [
                'id'            => $tx->id,
                'reference'     => $tx->reference,
                'api_reference' => $tx->api_reference,
                'user_id'       => $tx->user_id,
                'user_name'     => $tx->user?->name,
                'username'      => $tx->user?->username,
                'service_type'  => $tx->service_type,
                'provider'      => $tx->provider,
                'recipient'     => $tx->recipient,
                'amount'        => (float) $tx->amount,
                'status'        => $tx->status,
                'created_at'    => optional($tx->created_at)->toDateTimeString(),
            ])->toArray(),
        ];
    }

    private function searchWalletTransactions(array $args): array
    {
        $limit = min(max((int) ($args['limit'] ?? 20), 1), 50);
        $q = WalletTransaction::query()->with('user:id,name,username,email');

        if (!empty($args['type'])) {
            $q->where('type', $args['type']);
        }
        if (!empty($args['status'])) {
            $q->where('status', $args['status']);
        }
        if (!empty($args['reference'])) {
            $q->where('reference', 'like', '%' . $args['reference'] . '%');
        }
        if (!empty($args['keyword'])) {
            $q->where('description', 'like', '%' . $args['keyword'] . '%');
        }
        if (!empty($args['user_id'])) {
            $q->where('user_id', (int) $args['user_id']);
        }
        $this->applyDateRange($q, $args);

        $totalCount = (clone $q)->count();
        $totalAmount = (float) (clone $q)->sum('amount');
        $rows = $q->latest()->limit($limit)->get();

        return [
            'matching_count'  => $totalCount,
            'matching_amount' => round($totalAmount, 2),
            'transactions'    => $rows->map(fn (WalletTransaction $tx) => [
                'id'             => $tx->id,
                'reference'      => $tx->reference,
                'user_id'        => $tx->user_id,
                'user_name'      => $tx->user?->name,
                'type'           => $tx->type,
                'amount'         => (float) $tx->amount,
                'balance_before' => (float) $tx->balance_before,
                'balance_after'  => (float) $tx->balance_after,
                'description'    => $tx->description,
                'status'         => $tx->status,
                'created_at'     => optional($tx->created_at)->toDateTimeString(),
            ])->toArray(),
        ];
    }

    private function queryFundingAndA2c(array $args): array
    {
        $kind  = $args['kind'] ?? 'both';
        $limit = min(max((int) ($args['limit'] ?? 20), 1), 40);
        $out   = [];

        if (in_array($kind, ['funding', 'both'], true)) {
            $fq = FundingRequest::query()->with('user:id,name,username,email');
            if (!empty($args['status'])) $fq->where('status', $args['status']);
            if (!empty($args['user_id'])) $fq->where('user_id', (int) $args['user_id']);
            $this->applyDateRange($fq, $args);

            $out['funding_requests'] = [
                'matching_count'  => (clone $fq)->count(),
                'matching_amount' => round((float) (clone $fq)->sum('amount'), 2),
                'items'           => $fq->latest()->limit($limit)->get()->map(fn (FundingRequest $r) => [
                    'id'             => $r->id,
                    'user_id'        => $r->user_id,
                    'user_name'      => $r->user?->name,
                    'amount'         => (float) $r->amount,
                    'bank_reference' => $r->bank_reference,
                    'status'         => $r->status,
                    'admin_note'     => $r->admin_note,
                    'created_at'     => optional($r->created_at)->toDateTimeString(),
                ])->toArray(),
            ];
        }

        if (in_array($kind, ['airtime_to_cash', 'both'], true)) {
            $aq = AirtimeToCashRequest::query()->with('user:id,name,username,email');
            if (!empty($args['status'])) $aq->where('status', $args['status']);
            if (!empty($args['user_id'])) $aq->where('user_id', (int) $args['user_id']);
            $this->applyDateRange($aq, $args);

            $out['airtime_to_cash_requests'] = [
                'matching_count'  => (clone $aq)->count(),
                'matching_amount' => round((float) (clone $aq)->sum('amount'), 2),
                'items'           => $aq->latest()->limit($limit)->get()->map(fn (AirtimeToCashRequest $r) => [
                    'id'             => $r->id,
                    'user_id'        => $r->user_id,
                    'user_name'      => $r->user?->name,
                    'network'        => $r->network,
                    'phone'          => $r->phone,
                    'amount'         => (float) $r->amount,
                    'charge'         => (float) $r->charge,
                    'receive_amount' => (float) $r->receive_amount,
                    'status'         => $r->status,
                    'created_at'     => optional($r->created_at)->toDateTimeString(),
                ])->toArray(),
            ];
        }

        return $out;
    }

    private function queryApiLogs(array $args): array
    {
        $limit = min(max((int) ($args['limit'] ?? 15), 1), 30);
        $q = ApiLog::query();

        if (!empty($args['service'])) $q->where('service', $args['service']);
        if (!empty($args['provider'])) $q->where('provider', $args['provider']);
        if (!empty($args['channel'])) $q->where('channel', $args['channel']);
        if (array_key_exists('success', $args)) $q->where('success', (bool) $args['success']);
        if (!empty($args['http_status'])) $q->where('http_status', (int) $args['http_status']);
        if (!empty($args['reference'])) $q->where('reference', 'like', '%' . $args['reference'] . '%');
        $this->applyDateRange($q, $args);

        $providerStats = (clone $q)
            ->select(
                'provider',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as success_count'),
                DB::raw('SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failure_count'),
                DB::raw('ROUND(AVG(duration_ms), 0) as avg_duration_ms')
            )
            ->groupBy('provider')
            ->get()
            ->toArray();

        $logs = $q->orderByDesc('id')->limit($limit)->get();

        return [
            'provider_summary' => $providerStats,
            'logs'             => $logs->map(fn (ApiLog $log) => [
                'id'          => $log->id,
                'service'     => $log->service,
                'provider'    => $log->provider,
                'channel'     => $log->channel,
                'reference'   => $log->reference,
                'endpoint'    => $log->endpoint,
                'http_status' => $log->http_status,
                'duration_ms' => $log->duration_ms,
                'success'     => (bool) $log->success,
                'response'    => $log->response,
                'created_at'  => optional($log->created_at)->toDateTimeString(),
            ])->toArray(),
        ];
    }

    private function queryCatalogAndPricing(array $args): array
    {
        $module     = $args['module'] ?? 'all_summary';
        $onlyActive = (bool) ($args['only_active'] ?? false);
        $limit      = min(max((int) ($args['limit'] ?? 50), 1), 100);

        if ($module === 'all_summary') {
            return [
                'data_plans_total'    => DataPlan::count(),
                'data_plans_enabled'  => DataPlan::where('enabled', true)->count(),
                'cable_providers'     => CableProvider::count(),
                'cable_plans_enabled' => CablePlan::where('enabled', true)->count(),
                'electricity_discos'  => ElectricityDisco::where('enabled', true)->count(),
                'exam_pin_types'      => ExamPinType::count(),
                'network_airtime'     => NetworkAirtime::where('enabled', true)->count(),
                'betting_platforms'   => BettingPlatform::where('enabled', true)->count(),
                'active_coupons'      => Coupon::where('is_active', true)->count(),
                'bank_accounts'       => BankAccount::count(),
            ];
        }

        if ($module === 'data_plans') {
            $q = DataPlan::query();
            if (!empty($args['network_key'])) $q->where('network_key', $args['network_key']);
            if (!empty($args['data_type'])) $q->where('data_type', $args['data_type']);
            if ($onlyActive) $q->where('enabled', true);
            return [
                'count' => (clone $q)->count(),
                'plans' => $q->orderBy('network_key')->orderBy('amount')->limit($limit)
                    ->get(['id', 'network_key', 'data_type', 'plan_name', 'validity', 'amount', 'amount_agent', 'enabled'])
                    ->toArray(),
            ];
        }

        if ($module === 'cable') {
            return [
                'providers' => CableProvider::orderBy('sort_order')->get(['id', 'name', 'slug', 'enabled'])->toArray(),
                'plans'     => CablePlan::when($onlyActive, fn ($q) => $q->where('enabled', true))
                    ->orderBy('cable_provider_id')->orderBy('amount')->limit($limit)
                    ->get(['id', 'cable_provider_id', 'name', 'amount', 'enabled'])->toArray(),
            ];
        }

        if ($module === 'electricity') {
            return [
                'discos' => ElectricityDisco::when($onlyActive, fn ($q) => $q->where('enabled', true))
                    ->orderBy('sort_order')->limit($limit)->get(['id', 'name', 'slug', 'short_code', 'enabled'])->toArray(),
            ];
        }

        if ($module === 'epins') {
            return [
                'exam_pin_types' => ExamPinType::when($onlyActive, fn ($q) => $q->where('is_active', true))
                    ->orderBy('id')->get()->map(fn (ExamPinType $t) => [
                        'id'           => $t->id,
                        'name'         => $t->name,
                        'slug'         => $t->slug,
                        'amount'       => (float) $t->amount,
                        'is_active'    => (bool) $t->is_active,
                        'resolved_api' => $t->resolveApi() ?? 'vtpass',
                    ])->toArray(),
            ];
        }

        if ($module === 'airtime') {
            return [
                'networks' => NetworkAirtime::orderBy('sort_order')->get(['id', 'network_key', 'name', 'enabled'])->toArray(),
            ];
        }

        if ($module === 'betting') {
            return [
                'platforms' => BettingPlatform::orderBy('sort_order')->get(['id', 'name', 'slug', 'enabled'])->toArray(),
            ];
        }

        if ($module === 'coupons') {
            return [
                'coupons' => Coupon::when($onlyActive, fn ($q) => $q->where('is_active', true))
                    ->latest()->limit($limit)
                    ->get(['id', 'code', 'amount', 'max_uses', 'uses_count', 'is_active', 'expires_at'])->toArray(),
            ];
        }

        return [
            'bank_accounts' => BankAccount::all(['id', 'bank_name', 'account_number', 'account_name', 'short_code'])->toArray(),
        ];
    }

    private function queryCommunicationsAndLogs(array $args): array
    {
        $module = $args['module'] ?? 'login_logs';
        $limit  = min(max((int) ($args['limit'] ?? 20), 1), 40);

        $query = match ($module) {
            'bulksms'            => BulkSmsCampaign::query(),
            'emails'             => EmailCampaign::query(),
            'push_notifications' => PushNotification::query(),
            'printed_vouchers'   => PrintedVoucher::query(),
            default              => UserLoginLog::query(),
        };

        if (!empty($args['status'])) $query->where('status', $args['status']);
        if (!empty($args['user_id']) && !in_array($module, ['emails', 'push_notifications'], true)) {
            $query->where('user_id', (int) $args['user_id']);
        }
        $this->applyDateRange($query, $args);

        return [
            'module'         => $module,
            'matching_count' => (clone $query)->count(),
            'items'          => $query->latest()->limit($limit)->get()->toArray(),
        ];
    }

    private function getSystemConfigSummary(array $args): array
    {
        $prefix = trim((string) ($args['prefix'] ?? ''));
        $q = AppSetting::query();
        if ($prefix !== '') {
            $q->where('key', 'like', $prefix . '%');
        }

        $settings = [];
        foreach ($q->orderBy('key')->get(['key', 'value']) as $row) {
            if (preg_match(self::SECRET_KEY_PATTERN, $row->key)) {
                $settings[$row->key] = !empty($row->value) ? '[CONFIGURED]' : '[NOT SET]';
                continue;
            }
            $settings[$row->key] = $row->value;
        }

        return ['settings' => $settings];
    }

    private function listDatabaseSchema(array $args): array
    {
        $requestedTable = trim((string) ($args['table'] ?? ''));

        if ($requestedTable !== '') {
            if (in_array($requestedTable, self::BLOCKED_SQL_TABLES, true) || !Schema::hasTable($requestedTable)) {
                return ['error' => "Table '{$requestedTable}' is not available."];
            }
            $columns = array_values(array_diff(Schema::getColumnListing($requestedTable), self::SENSITIVE_COLUMNS));
            return ['table' => $requestedTable, 'columns' => $columns];
        }

        $tables = Schema::getTableListing();
        $visible = [];
        foreach ($tables as $t) {
            $short = str_contains($t, '.') ? substr($t, strpos($t, '.') + 1) : $t;
            if (!in_array($short, self::BLOCKED_SQL_TABLES, true)) {
                $visible[] = $short;
            }
        }
        sort($visible);

        return ['tables' => array_values(array_unique($visible))];
    }

    private function runReadonlyDatabaseQuery(array $args): array
    {
        $rawSql = trim((string) ($args['sql'] ?? ''));
        $sql    = rtrim($rawSql, "; \t\n\r\0\x0B");

        if ($sql === '') {
            return ['error' => 'SQL query cannot be empty.'];
        }

        // Must begin with SELECT or WITH
        if (!preg_match('/^\s*(SELECT|WITH)\b/i', $sql)) {
            return ['error' => 'Only read-only SELECT queries are allowed.'];
        }

        // Block multiple statements, comments with suspicious structure, and write/admin SQL keywords
        if (str_contains($sql, ';')) {
            return ['error' => 'Multiple SQL statements are not allowed.'];
        }

        $forbiddenPattern = '/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|REPLACE|CREATE|GRANT|REVOKE|EXEC|EXECUTE|CALL|PRAGMA|ATTACH|DETACH|VACUUM|LOAD_FILE|INTO\s+OUTFILE|INTO\s+DUMPFILE|SLEEP|BENCHMARK)\b/i';
        if (preg_match($forbiddenPattern, $sql)) {
            return ['error' => 'Write or system-modifying SQL keywords are strictly forbidden.'];
        }

        foreach (self::BLOCKED_SQL_TABLES as $blockedTable) {
            if (preg_match('/\b' . preg_quote($blockedTable, '/') . '\b/i', $sql)) {
                return ['error' => "Access to table '{$blockedTable}' is restricted."];
            }
        }

        foreach (self::SENSITIVE_COLUMNS as $col) {
            if (preg_match('/\b' . preg_quote($col, '/') . '\b/i', $sql)) {
                return ['error' => "Column '{$col}' is restricted and cannot be queried."];
            }
        }

        try {
            $rows = DB::select($sql);
        } catch (\Throwable $e) {
            return ['error' => 'Query error: ' . $e->getMessage()];
        }

        $totalRows = count($rows);
        $sliced    = array_slice($rows, 0, 100);
        $sanitized = array_map(function ($row) {
            $arr = (array) $row;
            foreach (self::SENSITIVE_COLUMNS as $col) {
                unset($arr[$col]);
            }
            if (isset($arr['key'], $arr['value']) && is_string($arr['key']) && preg_match(self::SECRET_KEY_PATTERN, $arr['key'])) {
                $arr['value'] = '[REDACTED]';
            }
            return $arr;
        }, $sliced);

        return [
            'row_count' => $totalRows,
            'truncated' => $totalRows > 100,
            'rows'      => $sanitized,
        ];
    }

    private function applyDateRange($query, array $args): void
    {
        if (!empty($args['date_from'])) {
            try {
                $query->where('created_at', '>=', Carbon::parse($args['date_from'])->startOfDay());
            } catch (\Throwable) {
            }
        }
        if (!empty($args['date_to'])) {
            try {
                $query->where('created_at', '<=', Carbon::parse($args['date_to'])->endOfDay());
            } catch (\Throwable) {
            }
        }
    }
}
