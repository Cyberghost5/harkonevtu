@extends('layouts.admin')

@section('title', 'API Keys Settings')
@section('heading', 'API Keys Settings')
@section('subheading', 'Edit everything pertaining to ' . \App\Models\AppSetting::get('site_name', 'PayPulse'))

@section('content')

<style>
    /* Dark mode styling overrides for settings cards and form inputs */
    .dark .admin-settings-card {
        background-color: #0f172a !important; /* bg-slate-900 */
        border-color: #1e293b !important; /* border-slate-800 */
    }
    .dark .admin-settings-card h3,
    .dark .admin-settings-card h4 {
        color: #ffffff !important;
    }
    .dark .admin-settings-card p,
    .dark .admin-settings-card span.text-slate-400,
    .dark .admin-settings-card span.text-slate-500,
    .dark .admin-settings-card p.text-slate-400 {
        color: #64748b !important; /* text-slate-500 */
    }
    .dark .admin-settings-card label {
        color: #94a3b8 !important; /* text-slate-400 */
    }
    .dark .admin-settings-card select,
    .dark .admin-settings-card input {
        background-color: #0f172a !important; /* bg-slate-900 */
        border-color: #334155 !important; /* border-slate-700 */
        color: #f1f5f9 !important; /* text-slate-100 */
    }
    .dark .admin-settings-card div.border-b,
    .dark .admin-settings-card div.border-slate-100,
    .dark .admin-settings-card div.divide-y > div {
        border-color: #1e293b !important; /* border-slate-800 */
    }
</style>

<div class="admin-settings-card bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

    {{-- Card header --}}
    <div class="px-6 pt-5 pb-4 border-b border-slate-100">
        <h3 class="text-base font-bold text-slate-800">{{ \App\Models\AppSetting::get('site_name', 'PayPulse') }} API Keys Settings</h3>
        <p class="text-xs text-slate-400 mt-0.5">{{ \App\Models\AppSetting::get('site_name', 'PayPulse') }} API Keys Settings</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.api-keys.update') }}">
        @csrf

        <div class="divide-y divide-slate-100">

            {{-- ── Flutterwave ──────────────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        Flutterwave
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://dashboard.flutterwave.com" target="_blank" class="text-blue-500 hover:underline">Flutterwave</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="flutterwave_status" value="0">
                        <input type="checkbox" name="flutterwave_status" value="1" {{ ($s['flutterwave_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-flutterwave">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['flutterwave_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['flutterwave_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-flutterwave" class="provider-content transition-all duration-300 {{ ($s['flutterwave_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Public Key</label>
                            <input type="text" name="flutterwave_public_key" value="{{ $s['flutterwave_public_key'] ?? '' }}"
                            placeholder="Enter Public Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Secret Key</label>
                            <input type="text" name="flutterwave_secret_key" value="{{ $s['flutterwave_secret_key'] ?? '' }}"
                            placeholder="Enter Secret Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Encryption Key</label>
                            <input type="text" name="flutterwave_encryption_key" value="{{ $s['flutterwave_encryption_key'] ?? '' }}"
                            placeholder="Enter Encryption Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">BVN</label>
                            <input type="text" name="flutterwave_bvn" value="{{ $s['flutterwave_bvn'] ?? '' }}"
                                   placeholder="Enter BVN"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── Paystack ─────────────────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        Paystack
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://dashboard.paystack.com" target="_blank" class="text-blue-500 hover:underline">Paystack</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="paystack_status" value="0">
                        <input type="checkbox" name="paystack_status" value="1" {{ ($s['paystack_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-paystack">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['paystack_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['paystack_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-paystack" class="provider-content transition-all duration-300 {{ ($s['paystack_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Public Key</label>
                            <input type="text" name="paystack_public_key" value="{{ $s['paystack_public_key'] ?? '' }}"
                                   placeholder="Enter Public Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Secret Key</label>
                            <input type="text" name="paystack_secret_key" value="{{ $s['paystack_secret_key'] ?? '' }}"
                                   placeholder="Enter Secret Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── Monnify ──────────────────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        Monnify
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://dashboard.monnify.com" target="_blank" class="text-blue-500 hover:underline">Monnify</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="monnify_status" value="0">
                        <input type="checkbox" name="monnify_status" value="1" {{ ($s['monnify_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-monnify">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['monnify_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['monnify_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-monnify" class="provider-content transition-all duration-300 {{ ($s['monnify_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="monnify_api_key" value="{{ $s['monnify_api_key'] ?? '' }}"
                                   placeholder="Enter API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Secret Key</label>
                            <input type="text" name="monnify_secret_key" value="{{ $s['monnify_secret_key'] ?? '' }}"
                                   placeholder="Enter Secret Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Contract Code</label>
                            <input type="text" name="monnify_contract_no" value="{{ $s['monnify_contract_no'] ?? '' }}"
                                   placeholder="Enter Contract Code"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Mode</label>
                            <select name="monnify_mode" class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                                <option value="sandbox" {{ ($s['monnify_mode'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Sandbox</option>
                                <option value="production" {{ ($s['monnify_mode'] ?? 'sandbox') === 'production' ? 'selected' : '' }}>Production</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── Payscribe ─────────────────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        Payscribe
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://payscribe.ng" target="_blank" class="text-blue-500 hover:underline">Payscribe</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="payscribe_status" value="0">
                        <input type="checkbox" name="payscribe_status" value="1" {{ ($s['payscribe_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-payscribe">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['payscribe_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['payscribe_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-payscribe" class="provider-content transition-all duration-300 {{ ($s['payscribe_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">
                                Secret Key (Webhook Secret)
                            </label>
                            <input type="text" name="payscribe_secret_key" value="{{ $s['payscribe_secret_key'] ?? '' }}"
                                   placeholder="ps_live_..."
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">
                                Public Key (API / Bearer Token)
                            </label>
                            <input type="text" name="payscribe_public_key" value="{{ $s['payscribe_public_key'] ?? '' }}"
                                   placeholder="pk_live_..."
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── SME Plug ─────────────────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        SME Plug
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://smeplug.ng" target="_blank" class="text-blue-500 hover:underline">SME Plug</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="smeplug_status" value="0">
                        <input type="checkbox" name="smeplug_status" value="1" {{ ($s['smeplug_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-smeplug">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['smeplug_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['smeplug_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-smeplug" class="provider-content transition-all duration-300 {{ ($s['smeplug_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-500 mb-1">
                                Private Key (API Bearer Token)
                            </label>
                            <input type="password" name="smeplug_private_key" value="{{ $s['smeplug_private_key'] ?? '' }}"
                                   placeholder="Enter SME Plug Private Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── VTU API: VTPass ──────────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        VTU API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://vtpass.com" target="_blank" class="text-blue-500 hover:underline">VTPass</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="vtpass_status" value="0">
                        <input type="checkbox" name="vtpass_status" value="1" {{ ($s['vtpass_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-vtpass">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['vtpass_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['vtpass_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-vtpass" class="provider-content transition-all duration-300 {{ ($s['vtpass_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Username / Email</label>
                            <input type="text" name="vtpass_username" value="{{ $s['vtpass_username'] ?? '' }}"
                                   placeholder="Enter Username / Email"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Password</label>
                            <input type="password" name="vtpass_password" value="{{ $s['vtpass_password'] ?? '' }}"
                                   placeholder="Enter Password"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="vtpass_api_key" value="{{ $s['vtpass_api_key'] ?? '' }}"
                                   placeholder="Enter API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Public Key</label>
                            <input type="text" name="vtpass_public_key" value="{{ $s['vtpass_public_key'] ?? '' }}"
                                   placeholder="Enter Public Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Secret Key</label>
                            <input type="password" name="vtpass_secret_key" value="{{ $s['vtpass_secret_key'] ?? '' }}"
                                   placeholder="Enter Secret Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-500 mb-1">Base URL (Default: https://vtpass.com)</label>
                            <input type="text" name="vtpass_base_url" value="{{ $s['vtpass_base_url'] ?? '' }}"
                                   placeholder="https://vtpass.com (or https://sandbox.vtpass.com for testing)"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── VTU API: Primebiller ─────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        VTU API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://primebiller.com" target="_blank" class="text-blue-500 hover:underline">Primebiller</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="primebiller_status" value="0">
                        <input type="checkbox" name="primebiller_status" value="1" {{ ($s['primebiller_status'] ?? '1') !== '0' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-primebiller">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['primebiller_status'] ?? '1') !== '0' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['primebiller_status'] ?? '1') !== '0' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-primebiller" class="provider-content transition-all duration-300 {{ ($s['primebiller_status'] ?? '1') !== '0' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="primebiller_api_key" value="{{ $s['primebiller_api_key'] ?? '' }}"
                                   placeholder="Enter API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── VTU API: Aabaxztech ──────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        VTU API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://aabaxztech.com" target="_blank" class="text-blue-500 hover:underline">Aabaxztech</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="aabaxztech_status" value="0">
                        <input type="checkbox" name="aabaxztech_status" value="1" {{ ($s['aabaxztech_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-aabaxztech">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['aabaxztech_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['aabaxztech_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-aabaxztech" class="provider-content transition-all duration-300 {{ ($s['aabaxztech_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Username</label>
                            <input type="text" name="aabaxztech_username" value="{{ $s['aabaxztech_username'] ?? '' }}"
                                   placeholder="Enter Username"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Password</label>
                            <input type="password" name="aabaxztech_password" value="{{ $s['aabaxztech_password'] ?? '' }}"
                                   placeholder="Enter Password"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="aabaxztech_api_key" value="{{ $s['aabaxztech_api_key'] ?? '' }}"
                                   placeholder="Enter API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── VTU API: AutoPilot ───────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        VTU API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://autopilot.com.ng" target="_blank" class="text-blue-500 hover:underline">AutoPilot</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="autopilot_status" value="0">
                        <input type="checkbox" name="autopilot_status" value="1" {{ ($s['autopilot_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-autopilot">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['autopilot_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['autopilot_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-autopilot" class="provider-content transition-all duration-300 {{ ($s['autopilot_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Email</label>
                            <input type="email" name="autopilot_email" value="{{ $s['autopilot_email'] ?? '' }}"
                                   placeholder="Enter Email"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="autopilot_api_key" value="{{ $s['autopilot_api_key'] ?? '' }}"
                                   placeholder="Enter API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── VTU API: Easyaccess ──────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        VTU API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://easyaccess.ng" target="_blank" class="text-blue-500 hover:underline">Easyaccess</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="easyaccess_status" value="0">
                        <input type="checkbox" name="easyaccess_status" value="1" {{ ($s['easyaccess_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-easyaccess">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['easyaccess_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['easyaccess_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-easyaccess" class="provider-content transition-all duration-300 {{ ($s['easyaccess_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="easyaccess_api_key" value="{{ $s['easyaccess_api_key'] ?? '' }}"
                                   placeholder="Enter API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── VTU API: LegitDataway ────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        VTU API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://legitdataway.com" target="_blank" class="text-blue-500 hover:underline">LegitDataway</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="legitdataway_status" value="0">
                        <input type="checkbox" name="legitdataway_status" value="1" {{ ($s['legitdataway_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-legitdataway">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['legitdataway_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['legitdataway_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-legitdataway" class="provider-content transition-all duration-300 {{ ($s['legitdataway_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Username</label>
                            <input type="text" name="legitdataway_username" value="{{ $s['legitdataway_username'] ?? '' }}"
                                   placeholder="Enter Username"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Password</label>
                            <input type="password" name="legitdataway_password" value="{{ $s['legitdataway_password'] ?? '' }}"
                                   placeholder="Enter Password"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="legitdataway_api_key" value="{{ $s['legitdataway_api_key'] ?? '' }}"
                                   placeholder="Enter API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── VTU API: Merrybills ──────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        VTU API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://merrybills.com" target="_blank" class="text-blue-500 hover:underline">Merrybills</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="merrybills_status" value="0">
                        <input type="checkbox" name="merrybills_status" value="1" {{ ($s['merrybills_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-merrybills">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['merrybills_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['merrybills_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-merrybills" class="provider-content transition-all duration-300 {{ ($s['merrybills_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Username</label>
                            <input type="text" name="merrybills_username" value="{{ $s['merrybills_username'] ?? '' }}"
                                   placeholder="Enter Username"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Password</label>
                            <input type="password" name="merrybills_password" value="{{ $s['merrybills_password'] ?? '' }}"
                                   placeholder="Enter Password"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Pin</label>
                            <input type="text" name="merrybills_pin" value="{{ $s['merrybills_pin'] ?? '' }}"
                                   placeholder="Enter Pin"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Token</label>
                            <input type="text" name="merrybills_token" value="{{ $s['merrybills_token'] ?? '' }}"
                                   placeholder="Enter Token"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── VTU API: Clubkonnect ─────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        VTU API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://clubkonnect.com" target="_blank" class="text-blue-500 hover:underline">Clubkonnect</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="clubkonnect_status" value="0">
                        <input type="checkbox" name="clubkonnect_status" value="1" {{ ($s['clubkonnect_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-clubkonnect">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['clubkonnect_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['clubkonnect_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-clubkonnect" class="provider-content transition-all duration-300 {{ ($s['clubkonnect_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">User ID</label>
                            <input type="text" name="clubkonnect_user_id" value="{{ $s['clubkonnect_user_id'] ?? '' }}"
                                   placeholder="Enter User ID"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="clubkonnect_api_key" value="{{ $s['clubkonnect_api_key'] ?? '' }}"
                                   placeholder="Enter API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── VTU API: Globacom ────────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        VTU API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://globacom.com" target="_blank" class="text-blue-500 hover:underline">Globacom</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="globacom_status" value="0">
                        <input type="checkbox" name="globacom_status" value="1" {{ ($s['globacom_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-globacom">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['globacom_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['globacom_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-globacom" class="provider-content transition-all duration-300 {{ ($s['globacom_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="globacom_xapi_key" value="{{ $s['globacom_xapi_key'] ?? '' }}"
                                   placeholder="Enter Consumer API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Account Email</label>
                            <input type="email" name="globacom_email" value="{{ $s['globacom_email'] ?? '' }}"
                                   placeholder="Enter Consumer Email"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Rating / Bucket ID</label>
                            <input type="text" name="globacom_bucket_id" value="{{ $s['globacom_bucket_id'] ?? '' }}"
                                   placeholder="Enter Rating ID"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Sponsor ID (Optional)</label>
                            <input type="text" name="globacom_sponsor_id" value="{{ $s['globacom_sponsor_id'] ?? '' }}"
                                   placeholder="Enter Sponsor ID"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── MTN ERS (SOAP API Gateway) ───────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        MTN ERS
                        <span class="text-sm font-normal text-slate-400">from
                            <span class="text-indigo-500">MTN</span>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="mtn_ers_status" value="0">
                        <input type="checkbox" name="mtn_ers_status" value="1" {{ ($s['mtn_ers_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-mtn-ers">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['mtn_ers_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['mtn_ers_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-mtn-ers" class="provider-content transition-all duration-300 {{ ($s['mtn_ers_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Username (Trade Partner ID)</label>
                            <input type="text" name="mtn_ers_username" value="{{ $s['mtn_ers_username'] ?? '' }}"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">PIN / Password</label>
                            <input type="password" name="mtn_ers_pin" value="{{ $s['mtn_ers_pin'] ?? '' }}"
                                   placeholder="Leave blank to keep current"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Originator MSISDN (Merchant Phone)</label>
                            <input type="text" name="mtn_ers_originator_msisdn" value="{{ $s['mtn_ers_originator_msisdn'] ?? '' }}"
                                   placeholder="e.g. 09062058470"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-slate-500 mb-1">SOAP Gateway Endpoint Url</label>
                            <input type="text" name="mtn_ers_endpoint" value="{{ $s['mtn_ers_endpoint'] ?? '' }}"
                                   placeholder="e.g. https://ers.seamless.se/services/ERSExchange3GPort"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Mode</label>
                            <select name="mtn_ers_mode" class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                                <option value="sandbox" {{ ($s['mtn_ers_mode'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Sandbox / Mock</option>
                                <option value="production" {{ ($s['mtn_ers_mode'] ?? 'sandbox') === 'production' ? 'selected' : '' }}>Production</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── Glo ERS (SOAP API Gateway) ───────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        Glo ERS
                        <span class="text-sm font-normal text-slate-400">from
                            <span class="text-indigo-500">Glo</span>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="glo_ers_status" value="0">
                        <input type="checkbox" name="glo_ers_status" value="1" {{ ($s['glo_ers_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-glo-ers">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['glo_ers_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['glo_ers_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-glo-ers" class="provider-content transition-all duration-300 {{ ($s['glo_ers_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Username (Trade Partner ID)</label>
                            <input type="text" name="glo_ers_username" value="{{ $s['glo_ers_username'] ?? '' }}"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Password / PIN</label>
                            <input type="password" name="glo_ers_password" value="{{ $s['glo_ers_password'] ?? '' }}"
                                   placeholder="Leave blank to keep current"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Client ID</label>
                            <input type="text" name="glo_ers_client_id" value="{{ $s['glo_ers_client_id'] ?? 'ERS' }}"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Distributor ID</label>
                            <input type="text" name="glo_ers_distributor_id" value="{{ $s['glo_ers_distributor_id'] ?? '' }}"
                                   placeholder="e.g. DIST1"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Distributor Sub-User ID (UserId)</label>
                            <input type="text" name="glo_ers_distributor_userid" value="{{ $s['glo_ers_distributor_userid'] ?? '' }}"
                                   placeholder="e.g. 9900"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Mode</label>
                            <select name="glo_ers_mode" class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                                <option value="sandbox" {{ ($s['glo_ers_mode'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Sandbox / Mock</option>
                                <option value="production" {{ ($s['glo_ers_mode'] ?? 'sandbox') === 'production' ? 'selected' : '' }}>Production</option>
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-slate-500 mb-1">SOAP Gateway Endpoint Url</label>
                            <input type="text" name="glo_ers_endpoint" value="{{ $s['glo_ers_endpoint'] ?? '' }}"
                                   placeholder="e.g. http://10.10.3.42:8914/topupservice/service"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── 9Mobile EVC (SOAP API Gateway) ───────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        9Mobile EVC
                        <span class="text-sm font-normal text-slate-400">from
                            <span class="text-emerald-600 font-semibold">9Mobile</span>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="nine_mobile_evc_status" value="0">
                        <input type="checkbox" name="nine_mobile_evc_status" value="1" {{ ($s['nine_mobile_evc_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-nine-mobile-evc">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['nine_mobile_evc_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['nine_mobile_evc_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-nine-mobile-evc" class="provider-content transition-all duration-300 {{ ($s['nine_mobile_evc_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">EVC Username</label>
                            <input type="text" name="nine_mobile_evc_username" value="{{ $s['nine_mobile_evc_username'] ?? '' }}"
                                   placeholder="Enter Username"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">EVC Password</label>
                            <input type="password" name="nine_mobile_evc_password" value="{{ $s['nine_mobile_evc_password'] ?? '' }}"
                                   placeholder="Leave blank to keep current"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">One-Way Header Key</label>
                            <input type="password" name="nine_mobile_evc_key" value="{{ $s['nine_mobile_evc_key'] ?? '' }}"
                                   placeholder="Leave blank to keep current"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">One-Way Header Token</label>
                            <input type="password" name="nine_mobile_evc_token" value="{{ $s['nine_mobile_evc_token'] ?? '' }}"
                                   placeholder="Leave blank to keep current"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Source ID</label>
                            <input type="text" name="nine_mobile_evc_source_id" value="{{ $s['nine_mobile_evc_source_id'] ?? '' }}"
                                   placeholder="e.g. 1001"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">ThirdParty ID</label>
                            <input type="text" name="nine_mobile_evc_third_party_id" value="{{ $s['nine_mobile_evc_third_party_id'] ?? '' }}"
                                   placeholder="e.g. 1001"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Channel ID</label>
                            <input type="text" name="nine_mobile_evc_channel_id" value="{{ $s['nine_mobile_evc_channel_id'] ?? 'WEB' }}"
                                   placeholder="e.g. WEB or API"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Mode</label>
                            <select name="nine_mobile_evc_mode" class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                                <option value="sandbox" {{ ($s['nine_mobile_evc_mode'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Sandbox / Mock</option>
                                <option value="production" {{ ($s['nine_mobile_evc_mode'] ?? 'sandbox') === 'production' ? 'selected' : '' }}>Production</option>
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-slate-500 mb-1">SOAP Gateway Endpoint Url</label>
                            <input type="text" name="nine_mobile_evc_endpoint" value="{{ $s['nine_mobile_evc_endpoint'] ?? '' }}"
                                   placeholder="e.g. https://<Host>:<Port>/EVC/SinglePointFulfilment/EVCPinlessInterfaceEndpoint"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── SMS API: Termii ──────────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        SMS API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://termii.com" target="_blank" class="text-blue-500 hover:underline">Termii</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="termii_status" value="0">
                        <input type="checkbox" name="termii_status" value="1" {{ ($s['termii_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-termii">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['termii_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['termii_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-termii" class="provider-content transition-all duration-300 {{ ($s['termii_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="termii_api_key" value="{{ $s['termii_api_key'] ?? '' }}"
                                   placeholder="Enter API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── SMS API: BulkSMSNigeria ──────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        SMS API
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://bulksmsnigeria.com" target="_blank" class="text-blue-500 hover:underline">BulkSMSNigeria</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="bulksms_status" value="0">
                        <input type="checkbox" name="bulksms_status" value="1" {{ ($s['bulksms_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-bulksms">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['bulksms_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['bulksms_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-bulksms" class="provider-content transition-all duration-300 {{ ($s['bulksms_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Sender ID</label>
                            <input type="text" name="bulksms_sender" value="{{ $s['bulksms_sender'] ?? '' }}"
                                   placeholder="Enter Sender ID"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">API Key</label>
                            <input type="text" name="bulksms_api_key" value="{{ $s['bulksms_api_key'] ?? '' }}"
                                   placeholder="Enter API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Standard Rate per unit (₦)</label>
                            <input type="text" name="bulksms_amount_per_unit" value="{{ $s['bulksms_amount_per_unit'] ?? '' }}"
                                   placeholder="e.g. 4.00"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Agent Tier Rate per unit (₦)</label>
                            <input type="text" name="bulksms_agent_rate" value="{{ $s['bulksms_agent_rate'] ?? '' }}"
                                   placeholder="e.g. 3.50"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Default Gateway / Delivery Route</label>
                            <select name="bulksms_gateway"
                                    class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                                <option value="direct-corporate" {{ ($s['bulksms_gateway'] ?? 'direct-corporate') === 'direct-corporate' ? 'selected' : '' }}>
                                    Corporate / DND Bypass (direct-corporate) — Recommended
                                </option>
                                <option value="direct-refund" {{ ($s['bulksms_gateway'] ?? '') === 'direct-refund' ? 'selected' : '' }}>
                                    Promotional Route (direct-refund)
                                </option>
                                <option value="corporate" {{ ($s['bulksms_gateway'] ?? '') === 'corporate' ? 'selected' : '' }}>
                                    Corporate Route (corporate)
                                </option>
                                <option value="otp" {{ ($s['bulksms_gateway'] ?? '') === 'otp' ? 'selected' : '' }}>
                                    Dedicated OTP Route (otp)
                                </option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── Onesignal ────────────────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        Onesignal
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://onesignal.com" target="_blank" class="text-blue-500 hover:underline">Onesignal</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="onesignal_status" value="0">
                        <input type="checkbox" name="onesignal_status" value="1" {{ ($s['onesignal_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-onesignal">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['onesignal_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['onesignal_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-onesignal" class="provider-content transition-all duration-300 {{ ($s['onesignal_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">OneSignal App ID</label>
                            <input type="text" name="onesignal_app_id" value="{{ $s['onesignal_app_id'] ?? '' }}"
                                   placeholder="e.g. 12345678-abcd-1234-abcd-1234567890ab"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">REST API Key (App API Key)</label>
                            <input type="text" name="onesignal_api_key" value="{{ $s['onesignal_api_key'] ?? '' }}"
                                   placeholder="os_v2_app_... or REST API Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── QoreID (KYC Verification) ────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        QoreID
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://qoreid.com" target="_blank" class="text-blue-500 hover:underline">QoreID</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="qoreid_status" value="0">
                        <input type="checkbox" name="qoreid_status" value="1" {{ ($s['qoreid_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-qoreid">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['qoreid_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['qoreid_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-qoreid" class="provider-content transition-all duration-300 {{ ($s['qoreid_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Client Key</label>
                            <input type="text" name="qoreid_client_key" value="{{ $s['qoreid_client_key'] ?? '' }}"
                                   placeholder="Enter Client Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Secret Key</label>
                            <input type="text" name="qoreid_secret_key" value="{{ $s['qoreid_secret_key'] ?? '' }}"
                                   placeholder="Enter Secret Key"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Mode</label>
                            <select name="qoreid_mode" class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                                <option value="sandbox" {{ ($s['qoreid_mode'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Sandbox</option>
                                <option value="production" {{ ($s['qoreid_mode'] ?? 'sandbox') === 'production' ? 'selected' : '' }}>Production</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── Google OAuth Sign-In ────────────────────────────────────── --}}
            <div class="px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        Google OAuth
                        <span class="text-sm font-normal text-slate-400">from
                            <a href="https://console.cloud.google.com/apis/credentials" target="_blank" class="text-blue-500 hover:underline">Google Cloud Console</a>
                        </span>
                    </h4>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="google_auth_status" value="0">
                        <input type="checkbox" name="google_auth_status" value="1" {{ ($s['google_auth_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-google-auth">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['google_auth_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['google_auth_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-google-auth" class="provider-content transition-all duration-300 {{ ($s['google_auth_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Google Client ID</label>
                            <input type="text" name="google_client_id" value="{{ $s['google_client_id'] ?? '' }}"
                                   placeholder="Enter Google Client ID"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Google Client Secret</label>
                            <input type="password" name="google_client_secret" value="{{ $s['google_client_secret'] ?? '' }}"
                                   placeholder="Leave empty to keep existing secret"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-500 mb-1">Authorized Redirect URI</label>
                            <input type="text" name="google_redirect_uri" value="{{ $s['google_redirect_uri'] ?? url('/auth/google/callback') }}"
                                   placeholder="{{ url('/auth/google/callback') }}"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── Google Gemini AI (Super Admin System Assistant) ──────── --}}
            <div class="px-6 py-6 border-b border-slate-100">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <div>
                        <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                            Google Gemini AI
                            <span class="text-sm font-normal text-slate-400">from
                                <span class="text-indigo-500 font-semibold">Google AI Studio</span>
                            </span>
                            @if(!empty($s['gemini_api_key']) || config('services.gemini.api_key'))
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">API Key Configured</span>
                            @endif
                        </h4>
                        <p class="text-xs text-slate-500 mt-0.5">Powers the Super Admin Gemini Workspace for read-only natural-language system queries.</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="hidden" name="gemini_status" value="0">
                        <input type="checkbox" name="gemini_status" value="1" {{ ($s['gemini_status'] ?? '1') === '1' ? 'checked' : '' }}
                               class="sr-only peer provider-toggle" data-target="section-gemini-ai">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-vtu-primary"></div>
                        <span class="ml-2.5 text-xs font-bold status-label uppercase tracking-wider {{ ($s['gemini_status'] ?? '1') === '1' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                            {{ ($s['gemini_status'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>
                <div id="section-gemini-ai" class="provider-content transition-all duration-300 {{ ($s['gemini_status'] ?? '1') === '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Gemini API Key</label>
                            <input type="password" name="gemini_api_key" value="" autocomplete="new-password"
                                   placeholder="{{ !empty($s['gemini_api_key']) ? 'Saved — leave blank to keep existing key' : 'AIza... (or set GEMINI_API_KEY in .env)' }}"
                                   class="w-full px-3 py-2 text-sm font-mono border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Default Gemini Model</label>
                            <select name="gemini_model" class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                                @php $curGeminiModel = $s['gemini_model'] ?? 'gemini-helium'; @endphp
                                <option value="gemini-helium" {{ $curGeminiModel === 'gemini-helium' ? 'selected' : '' }}>Gemini Helium (gemini-helium) — Fast Default</option>
                                <option value="gemini-4-neon" {{ $curGeminiModel === 'gemini-4-neon' ? 'selected' : '' }}>Gemini 4 Neon (gemini-4-neon) — Frontier</option>
                                <option value="gemini-4-carbon" {{ $curGeminiModel === 'gemini-4-carbon' ? 'selected' : '' }}>Gemini 4 Carbon (gemini-4-carbon) — Deep Reasoning</option>
                                <option value="gemini-3.5-flash-lite" {{ $curGeminiModel === 'gemini-3.5-flash-lite' ? 'selected' : '' }}>Gemini 3.5 Flash-Lite (gemini-3.5-flash-lite) — Ultra-Fast</option>
                                <option value="gemini-4-hydrogen" {{ $curGeminiModel === 'gemini-4-hydrogen' ? 'selected' : '' }}>Gemini 4 Hydrogen (gemini-4-hydrogen)</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── KYC Verification Provider ────────────────────────────── --}}
            <div class="px-6 py-6 border-b border-slate-100">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <div>
                        <h4 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                            KYC Verification Provider
                        </h4>
                        <p class="text-xs text-slate-500 mt-0.5">Select the active service provider used to verify customer identity (BVN / NIN lookup).</p>
                    </div>
                    <div>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ ($s['kyc_provider'] ?? 'qoreid') === 'payscribe' ? 'bg-indigo-100 text-indigo-700' : 'bg-blue-100 text-blue-700' }}">
                            Active: {{ ($s['kyc_provider'] ?? 'qoreid') === 'payscribe' ? 'PayScribe (BVN Lookup)' : 'QoreID' }}
                        </span>
                    </div>
                </div>

                <div class="max-w-md">
                    <label class="block text-xs font-medium text-slate-500 mb-1">Active KYC Verification Service</label>
                    <select name="kyc_provider" class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-semibold text-slate-700">
                        <option value="qoreid" {{ ($s['kyc_provider'] ?? 'qoreid') === 'qoreid' ? 'selected' : '' }}>
                            QoreID
                        </option>
                        <option value="payscribe" {{ ($s['kyc_provider'] ?? 'qoreid') === 'payscribe' ? 'selected' : '' }}>
                            PayScribe
                        </option>
                    </select>
                </div>
            </div>

            {{-- ── Other Payment Settings ───────────────────────────────── --}}
            <div class="px-6 py-6">
                <h4 class="text-lg font-bold text-slate-800 mb-4">Other Payment Settings</h4>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-500 mb-1">Transaction Charge [Card / ATM Funding]</label>
                        <div class="flex gap-2">
                            <input type="text" name="tx_charge_m2m" value="{{ $s['tx_charge_m2m'] ?? '0' }}"
                                   placeholder="e.g. 1.5 or 50"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                            <select name="tx_charge_m2m_type" class="w-36 px-2 py-2 text-xs border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                                <option value="percentage" {{ ($s['tx_charge_m2m_type'] ?? 'percentage') === 'percentage' ? 'selected' : '' }}>Percentage (%)</option>
                                <option value="flat" {{ ($s['tx_charge_m2m_type'] ?? '') === 'flat' ? 'selected' : '' }}>Flat (₦)</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500 mb-1">Transaction Charge [Auto Bank Transfer / DVA]</label>
                        <div class="flex gap-2">
                            <input type="text" name="tx_charge_bank" value="{{ $s['tx_charge_bank'] ?? '0' }}"
                                   placeholder="e.g. 50 or 1.0"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                            <select name="tx_charge_bank_type" class="w-36 px-2 py-2 text-xs border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                                <option value="flat" {{ ($s['tx_charge_bank_type'] ?? 'flat') === 'flat' ? 'selected' : '' }}>Flat (₦)</option>
                                <option value="percentage" {{ ($s['tx_charge_bank_type'] ?? '') === 'percentage' ? 'selected' : '' }}>Percentage (%)</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500 mb-1">Active Card/ATM Payment Gateway</label>
                        <select name="active_gateway" class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                            <option value="paystack" {{ ($s['active_gateway'] ?? 'paystack') === 'paystack' ? 'selected' : '' }}>Paystack</option>
                            <option value="flutterwave" {{ ($s['active_gateway'] ?? 'paystack') === 'flutterwave' ? 'selected' : '' }}>Flutterwave</option>
                            <option value="monnify" {{ ($s['active_gateway'] ?? 'paystack') === 'monnify' ? 'selected' : '' }}>Monnify</option>
                            <option value="payscribe" {{ ($s['active_gateway'] ?? 'paystack') === 'payscribe' ? 'selected' : '' }}>PayScribe</option>
                        </select>
                    </div>
                </div>
            </div>

            {{-- ── Airtime2Cash Parameters ──────────────────────────────── --}}
            <div class="px-6 py-6 border-b border-slate-100">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h4 class="text-lg font-bold text-slate-800">Airtime2Cash Parameters (4 Networks)</h4>
                        <p class="text-xs text-slate-500">Configure dedicated receiving phone lines and conversion rates for all 4 telecommunication networks.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        4 Networks Active
                    </span>
                </div>

                {{-- 4 Dedicated Network Lines Grid --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                    {{-- 1. MTN --}}
                    <div class="p-4 rounded-xl border border-amber-200 bg-amber-50/40 space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="h-7 w-7 rounded-lg bg-yellow-400 text-black font-black text-xs flex items-center justify-center shadow-sm">MTN</span>
                                <div>
                                    <span class="text-xs font-bold text-slate-800">MTN Nigeria</span>
                                    <span class="text-[10px] text-amber-700 block">Protocol: Share 'N' Sell (*321#)</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2.5">
                                <span class="text-[10px] font-semibold uppercase tracking-wider text-amber-700 bg-amber-100 px-2 py-0.5 rounded-full">On-Net</span>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="hidden" name="airtime2cash_status_mtn" value="0">
                                    <input type="checkbox" name="airtime2cash_status_mtn" value="1" {{ ($s['airtime2cash_status_mtn'] ?? '1') === '1' ? 'checked' : '' }}
                                           class="sr-only peer provider-toggle">
                                    <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-500"></div>
                                    <span class="ml-2 text-xs font-bold status-label uppercase tracking-wider {{ ($s['airtime2cash_status_mtn'] ?? '1') === '1' ? 'text-emerald-600' : 'text-slate-400' }}">
                                        {{ ($s['airtime2cash_status_mtn'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                                    </span>
                                </label>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">MTN Receiver Phone Number</label>
                                <input type="text" name="airtime2cash_phone_mtn" value="{{ $s['airtime2cash_phone_mtn'] ?? '' }}"
                                       placeholder="e.g. 08031234567"
                                       class="w-full px-3 py-2 text-sm font-mono border border-amber-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/30">
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Charge (%)</label>
                                <input type="text" name="airtime2cash_charge_mtn" value="{{ $s['airtime2cash_charge_mtn'] ?? '' }}"
                                       placeholder="e.g. 20"
                                       class="w-full px-3 py-2 text-sm border border-amber-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/30">
                            </div>
                        </div>
                    </div>

                    {{-- 2. AIRTEL --}}
                    <div class="p-4 rounded-xl border border-red-200 bg-red-50/40 space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="h-7 w-7 rounded-lg bg-red-600 text-white font-black text-xs flex items-center justify-center shadow-sm">AIR</span>
                                <div>
                                    <span class="text-xs font-bold text-slate-800">Airtel Nigeria</span>
                                    <span class="text-[10px] text-red-700 block">Protocol: Me2U (*432#)</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2.5">
                                <span class="text-[10px] font-semibold uppercase tracking-wider text-red-700 bg-red-100 px-2 py-0.5 rounded-full">On-Net</span>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="hidden" name="airtime2cash_status_airtel" value="0">
                                    <input type="checkbox" name="airtime2cash_status_airtel" value="1" {{ ($s['airtime2cash_status_airtel'] ?? '1') === '1' ? 'checked' : '' }}
                                           class="sr-only peer provider-toggle">
                                    <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-500"></div>
                                    <span class="ml-2 text-xs font-bold status-label uppercase tracking-wider {{ ($s['airtime2cash_status_airtel'] ?? '1') === '1' ? 'text-emerald-600' : 'text-slate-400' }}">
                                        {{ ($s['airtime2cash_status_airtel'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                                    </span>
                                </label>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Airtel Receiver Phone Number</label>
                                <input type="text" name="airtime2cash_phone_airtel" value="{{ $s['airtime2cash_phone_airtel'] ?? '' }}"
                                       placeholder="e.g. 08021234567"
                                       class="w-full px-3 py-2 text-sm font-mono border border-red-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-red-500/30">
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Charge (%)</label>
                                <input type="text" name="airtime2cash_charge_airtel" value="{{ $s['airtime2cash_charge_airtel'] ?? '' }}"
                                       placeholder="e.g. 20"
                                       class="w-full px-3 py-2 text-sm border border-red-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-red-500/30">
                            </div>
                        </div>
                    </div>

                    {{-- 3. GLO --}}
                    <div class="p-4 rounded-xl border border-emerald-200 bg-emerald-50/40 space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="h-7 w-7 rounded-lg bg-emerald-600 text-white font-black text-xs flex items-center justify-center shadow-sm">GLO</span>
                                <div>
                                    <span class="text-xs font-bold text-slate-800">Globacom (Glo)</span>
                                    <span class="text-[10px] text-emerald-700 block">Protocol: EasyShare (*131#)</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2.5">
                                <span class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full">On-Net</span>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="hidden" name="airtime2cash_status_glo" value="0">
                                    <input type="checkbox" name="airtime2cash_status_glo" value="1" {{ ($s['airtime2cash_status_glo'] ?? '1') === '1' ? 'checked' : '' }}
                                           class="sr-only peer provider-toggle">
                                    <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-500"></div>
                                    <span class="ml-2 text-xs font-bold status-label uppercase tracking-wider {{ ($s['airtime2cash_status_glo'] ?? '1') === '1' ? 'text-emerald-600' : 'text-slate-400' }}">
                                        {{ ($s['airtime2cash_status_glo'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                                    </span>
                                </label>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Glo Receiver Phone Number</label>
                                <input type="text" name="airtime2cash_phone_glo" value="{{ $s['airtime2cash_phone_glo'] ?? '' }}"
                                       placeholder="e.g. 08051234567"
                                       class="w-full px-3 py-2 text-sm font-mono border border-emerald-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30">
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Charge (%)</label>
                                <input type="text" name="airtime2cash_charge_glo" value="{{ $s['airtime2cash_charge_glo'] ?? '' }}"
                                       placeholder="e.g. 20"
                                       class="w-full px-3 py-2 text-sm border border-emerald-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30">
                            </div>
                        </div>
                    </div>

                    {{-- 4. 9MOBILE --}}
                    <div class="p-4 rounded-xl border border-teal-200 bg-teal-50/40 space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="h-7 w-7 rounded-lg bg-teal-800 text-lime-300 font-black text-xs flex items-center justify-center shadow-sm">9MOB</span>
                                <div>
                                    <span class="text-xs font-bold text-slate-800">9mobile (Etisalat)</span>
                                    <span class="text-[10px] text-teal-700 block">Protocol: Airtime Transfer (*223#)</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2.5">
                                <span class="text-[10px] font-semibold uppercase tracking-wider text-teal-700 bg-teal-100 px-2 py-0.5 rounded-full">On-Net</span>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="hidden" name="airtime2cash_status_9mobile" value="0">
                                    <input type="checkbox" name="airtime2cash_status_9mobile" value="1" {{ ($s['airtime2cash_status_9mobile'] ?? '1') === '1' ? 'checked' : '' }}
                                           class="sr-only peer provider-toggle">
                                    <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-500"></div>
                                    <span class="ml-2 text-xs font-bold status-label uppercase tracking-wider {{ ($s['airtime2cash_status_9mobile'] ?? '1') === '1' ? 'text-emerald-600' : 'text-slate-400' }}">
                                        {{ ($s['airtime2cash_status_9mobile'] ?? '1') === '1' ? 'Enabled' : 'Disabled' }}
                                    </span>
                                </label>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">9mobile Receiver Phone Number</label>
                                <input type="text" name="airtime2cash_phone_9mobile" value="{{ $s['airtime2cash_phone_9mobile'] ?? '' }}"
                                       placeholder="e.g. 08091234567"
                                       class="w-full px-3 py-2 text-sm font-mono border border-teal-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Charge (%)</label>
                                <input type="text" name="airtime2cash_charge_9mobile" value="{{ $s['airtime2cash_charge_9mobile'] ?? '' }}"
                                       placeholder="e.g. 20"
                                       class="w-full px-3 py-2 text-sm border border-teal-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Global Transaction Limits --}}
                <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/60">
                    <div class="flex items-center justify-between mb-3">
                        <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Transaction Limits</p>
                        <span class="text-[11px] text-slate-400">Allowed range per conversion request</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Min. Amount (₦)</label>
                            <input type="text" name="airtime2cash_min_per_payment" value="{{ $s['airtime2cash_min_per_payment'] ?? '' }}"
                                   placeholder="e.g. 500"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Max. Amount (₦)</label>
                            <input type="text" name="airtime2cash_max_per_payment" value="{{ $s['airtime2cash_max_per_payment'] ?? '' }}"
                                   placeholder="e.g. 50000"
                                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── Referral Commission ──────────────────────────────────── --}}
            <div class="px-6 py-6">
                <h4 class="text-lg font-bold text-slate-800 mb-4">Referral Commission</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-500 mb-1">Referral Commission (%)</label>
                        <input type="text" name="referral_commission" value="{{ $s['referral_commission'] ?? '0' }}"
                               placeholder="Enter Referral Commission"
                               class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500 mb-1">Referral Min. Withdrawal Amount (₦)</label>
                        <input type="text" name="referral_min_withdrawal" value="{{ $s['referral_min_withdrawal'] ?? '0' }}"
                               placeholder="Enter Minimum Withdrawal Amount"
                               class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500 mb-1">Referral Min. Total Spent (₦)</label>
                        <input type="text" name="referral_min_total_spent" value="{{ $s['referral_min_total_spent'] ?? '0' }}"
                               placeholder="Enter Minimum Total Spent"
                               class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                    </div>
                </div>
            </div>

            {{-- ── Save ─────────────────────────────────────────────────── --}}
            <div class="px-6 py-5">
                <button type="submit"
                        class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-semibold text-white rounded-xl shadow-sm transition-opacity hover:opacity-90"
                        style="background:{{ $themeColor }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/></svg>
                    Save
                </button>
            </div>

        </div>{{-- /divide-y --}}
    </form>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.provider-toggle').forEach(function(toggle) {
        toggle.addEventListener('change', function() {
            const targetId = this.getAttribute('data-target');
            const targetContent = document.getElementById(targetId);
            const label = this.closest('label').querySelector('.status-label');
            
            if (this.checked) {
                if (targetContent) targetContent.classList.remove('hidden');
                if (label) {
                    label.textContent = 'Enabled';
                    label.className = 'ml-2.5 text-xs font-bold status-label uppercase tracking-wider text-emerald-600 dark:text-emerald-400';
                }
            } else {
                if (targetContent) targetContent.classList.add('hidden');
                if (label) {
                    label.textContent = 'Disabled';
                    label.className = 'ml-2.5 text-xs font-bold status-label uppercase tracking-wider text-slate-400 dark:text-slate-500';
                }
            }
        });
    });
});
</script>

@endsection
