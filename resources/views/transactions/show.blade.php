@extends('layouts.dashboard')

@section('title', 'Receipt – ' . $transaction->reference)

@section('styles')
<style>
    @media print {
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        html, body {
            height: auto !important;
            overflow: visible !important;
            background: #ffffff !important;
            color: #0f172a !important;
        }
        body > div.flex,
        .flex-1.flex.flex-col,
        main {
            height: auto !important;
            overflow: visible !important;
            display: block !important;
            padding: 0 !important;
            margin: 0 !important;
            background: #ffffff !important;
        }
        body > div:not(.flex),
        #sidebar,
        header,
        #mobile-overlay,
        #pin-modal,
        [role="dialog"],
        .flex-1 > *:not(main),
        .print\:hidden {
            display: none !important;
        }
        #receipt-card {
            box-shadow: none !important;
            border: 1px solid #cbd5e1 !important;
            max-width: 100% !important;
            background: #ffffff !important;
            color: #0f172a !important;
        }
        #receipt-card * {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
    }
</style>
@endsection

@section('content')
@php
    $status = strtolower((string) ($transaction->status ?? 'success'));
    $statusClasses = match($status) {
        'success', 'successful', 'paid', 'completed' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-400 border-emerald-200 dark:border-emerald-700',
        'pending'  => 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-400 border-amber-200 dark:border-amber-700',
        'failed'   => 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-400 border-rose-200 dark:border-rose-700',
        'refunded' => 'bg-blue-100 text-blue-700 dark:bg-blue-500/20 dark:text-blue-400 border-blue-200 dark:border-blue-700',
        default    => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border-slate-200 dark:border-slate-700',
    };

    $serviceLabels = [
        'airtime'     => 'Airtime Top-Up',
        'data'        => 'Data Bundle',
        'electricity' => 'Electricity Bill',
        'cable'       => 'Cable TV Subscription',
        'epin'        => 'Exam Result PIN',
        'betting'     => 'Betting Funding',
    ];
    $networkLabels = ['mtn' => 'MTN', 'airtel' => 'Airtel', 'glo' => 'Glo', 'etisalat' => '9mobile'];
    $serviceLabel  = $serviceTx ? ($serviceLabels[$serviceTx->service_type] ?? ucfirst(str_replace('_', ' ', (string) $serviceTx->service_type))) : ('Wallet ' . ucfirst((string) ($walletTx->type ?? 'Transaction')));
    $providerLabel = $serviceTx && !empty($serviceTx->provider)
        ? ($networkLabels[strtolower((string) $serviceTx->provider)] ?? strtoupper((string) $serviceTx->provider))
        : ($walletTx->metadata['gateway'] ?? ($walletTx->metadata['source'] ?? null));
@endphp

<div class="max-w-3xl mx-auto space-y-5">

    {{-- Top Navigation & Action Bar (hidden when printing) --}}
    <div class="print:hidden flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('transactions', ['tab' => $type === 'wallet' ? 'wallet' : 'services']) }}"
           class="inline-flex items-center gap-2 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:text-vtu-primary dark:hover:text-indigo-400 transition-colors">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            Back to Transactions
        </a>

        <div class="flex flex-wrap items-center gap-2.5">
            @if($whatsappUrl)
            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs sm:text-sm font-semibold text-white shadow-sm hover:opacity-90 transition-opacity"
               style="background: #25D366"
               title="Send credentials to {{ $rawWhatsapp }}">
                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.391c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2zm5.828 14.125c-.25.703-1.438 1.344-2 1.422-.516.078-1.172.109-1.891-.125-.438-.141-1-.328-1.734-.641-3.047-1.313-5.031-4.391-5.188-4.594-.156-.203-1.234-1.641-1.234-3.125 0-1.484.781-2.219 1.063-2.516.281-.297.609-.375.813-.375.203 0 .406.016.578.016.188 0 .438-.078.688.516.25.609.859 2.094.938 2.25.078.156.125.344.031.547-.094.203-.141.328-.297.5-.156.172-.313.391-.453.516-.156.141-.313.297-.141.594.172.297.766 1.266 1.641 2.047 1.125 1 2.078 1.313 2.375 1.469.297.156.469.125.641-.078.172-.203.734-.859.938-1.156.203-.297.406-.25.672-.156.266.094 1.719.813 2.016.953.297.141.484.219.563.344.078.125.078.719-.172 1.422z"/>
                </svg>
                Share on WhatsApp
            </a>
            @endif

            <button type="button" onclick="window.print()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs sm:text-sm font-semibold text-white bg-vtu-primary hover:bg-indigo-600 shadow-sm transition-colors">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                Print Receipt
            </button>
        </div>
    </div>

    {{-- Receipt Card --}}
    <div id="receipt-card" class="rounded-2xl bg-white dark:bg-vtu-darkCard border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">

        {{-- Receipt Brand Header --}}
        <div class="px-6 py-6 border-b border-slate-100 dark:border-slate-700/70 bg-slate-50/70 dark:bg-slate-800/40 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                @if(!empty($siteLogo1))
                    <img src="{{ Storage::url($siteLogo1) }}" alt="{{ $siteName }}" class="h-10 w-10 rounded-xl object-contain bg-white p-1 border border-slate-200">
                @endif
                <div>
                    <h1 class="text-lg font-outfit font-bold text-slate-900 dark:text-white">{{ $siteName }}</h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Official Transaction Receipt</p>
                </div>
            </div>
            <div class="text-right">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider border {{ $statusClasses }}">
                    {{ ucfirst($status) }}
                </span>
                <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ $transaction->created_at->format('d M Y, h:i A') }}</p>
            </div>
        </div>

        {{-- Amount Hero --}}
        <div class="px-6 py-6 text-center border-b border-slate-100 dark:border-slate-700/70">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1">
                {{ $serviceLabel }}
            </p>
            <p class="text-3xl sm:text-4xl font-outfit font-extrabold {{ ($type === 'wallet' && $walletTx?->isCredit()) ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }}">
                @if($type === 'wallet' && $walletTx){{ $walletTx->isCredit() ? '+' : '-' }}@endif₦{{ number_format((float) $transaction->amount, 2) }}
            </p>
            @if($planName)
                <p class="mt-1.5 text-sm font-medium text-slate-600 dark:text-slate-300">{{ $planName }}</p>
            @elseif($walletTx && !empty($walletTx->description))
                <p class="mt-1.5 text-sm text-slate-600 dark:text-slate-300">{{ $walletTx->description }}</p>
            @endif
        </div>

        {{-- Special Credentials Section (Electricity Token / Exam PINs / Cable) --}}
        @if($token || !empty($examPins))
        <div class="px-6 py-5 border-b border-slate-100 dark:border-slate-700/70 bg-indigo-50/40 dark:bg-indigo-500/5 space-y-3">
            @if($token)
            <div class="rounded-xl border border-indigo-200 dark:border-indigo-500/30 bg-white dark:bg-slate-800/80 p-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Electricity Meter Token</p>
                    <p class="font-mono text-lg sm:text-xl font-bold text-vtu-primary dark:text-indigo-400 tracking-wider break-all">{{ $token }}</p>
                    @if($units)
                        <p class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 mt-1">Units: {{ $units }}</p>
                    @endif
                </div>
                <button type="button" onclick="copyText('{{ addslashes((string) $token) }}', this)"
                        class="print:hidden px-3 py-2 rounded-xl text-xs font-semibold bg-indigo-50 dark:bg-indigo-500/10 text-vtu-primary hover:bg-indigo-100 dark:hover:bg-indigo-500/20 transition-colors">
                    Copy Token
                </button>
            </div>
            @endif

            @if(!empty($examPins))
            <div>
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        Purchased Exam PIN(s) ({{ count($examPins) }})
                    </p>
                    <a href="{{ route('services.epins.download-pdf', ['ids' => $serviceTx->id]) }}" target="_blank"
                       class="print:hidden inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 text-white transition-colors">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        Download Transaction PDF
                    </a>
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    @foreach($examPins as $idx => $p)
                    <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/80 p-3.5 flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-[11px] font-semibold text-slate-400 mb-0.5">PIN {{ $idx + 1 }}</p>
                            <p class="font-mono font-bold text-sm text-slate-900 dark:text-white break-all">{{ $p['pin'] }}</p>
                            @if(!empty($p['serial']))
                                <p class="font-mono text-xs text-slate-500 dark:text-slate-400 mt-0.5 break-all">Serial: {{ $p['serial'] }}</p>
                            @endif
                        </div>
                        <div class="print:hidden flex items-center gap-1 shrink-0">
                            <a href="{{ route('services.epins.download-pdf', ['ids' => $serviceTx->id, 'pin_index' => $idx]) }}" target="_blank"
                               title="Download this PIN as PDF"
                               class="p-1.5 rounded-lg text-emerald-600 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-500/10 transition-colors">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                            </a>
                            <button type="button"
                                    onclick="copyText('{{ addslashes($p['pin']) }}', this)"
                                    title="Copy PIN"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-vtu-primary hover:bg-indigo-50 dark:hover:bg-indigo-500/10 transition-colors">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
        @endif

        {{-- Full Transaction Details List --}}
        <div class="px-6 py-5 divide-y divide-slate-100 dark:divide-slate-700/60 text-sm">
            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">Reference</span>
                <div class="flex items-center gap-2 text-right">
                    <span class="font-mono text-xs sm:text-sm font-semibold text-slate-900 dark:text-white break-all">{{ $transaction->reference }}</span>
                    <button type="button" onclick="copyText('{{ addslashes((string) $transaction->reference) }}', this)"
                            class="print:hidden text-slate-400 hover:text-vtu-primary transition-colors" title="Copy Reference">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                        </svg>
                    </button>
                </div>
            </div>

            @if($serviceTx && !empty($serviceTx->api_reference) && $serviceTx->api_reference !== $transaction->reference)
            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">External Reference</span>
                <span class="font-mono text-xs text-slate-700 dark:text-slate-300 break-all text-right">{{ $serviceTx->api_reference }}</span>
            </div>
            @endif

            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">Service / Type</span>
                <span class="font-semibold text-slate-900 dark:text-white text-right">{{ $serviceLabel }}</span>
            </div>

            @if($providerLabel)
            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">Provider</span>
                <span class="font-semibold text-slate-900 dark:text-white text-right">{{ $providerLabel }}</span>
            </div>
            @endif

            @if($serviceTx && !empty($serviceTx->recipient))
            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">Recipient / Account</span>
                <span class="font-mono font-semibold text-slate-900 dark:text-white text-right">{{ $serviceTx->recipient }}</span>
            </div>
            @endif

            @if($customerName)
            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">Customer Name</span>
                <span class="font-semibold text-slate-900 dark:text-white text-right">{{ $customerName }}</span>
            </div>
            @endif

            @if($customerAddr)
            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">Service Address</span>
                <span class="text-slate-700 dark:text-slate-300 text-right max-w-xs">{{ $customerAddr }}</span>
            </div>
            @endif

            @if($walletTx)
            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">Balance Before</span>
                <span class="font-mono text-slate-700 dark:text-slate-300">₦{{ number_format((float) ($walletTx->balance_before ?? 0), 2) }}</span>
            </div>
            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">Balance After</span>
                <span class="font-mono font-semibold text-slate-900 dark:text-white">₦{{ number_format((float) ($walletTx->balance_after ?? 0), 2) }}</span>
            </div>
            @endif

            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">Account Holder</span>
                <span class="font-medium text-slate-700 dark:text-slate-300 text-right">{{ $user->displayName() }} ({{ $user->email }})</span>
            </div>

            <div class="py-3 flex items-center justify-between gap-4">
                <span class="text-slate-500 dark:text-slate-400">Date &amp; Time</span>
                <span class="font-medium text-slate-700 dark:text-slate-300 text-right">{{ $transaction->created_at->format('d M Y, h:i:s A') }}</span>
            </div>
        </div>

        {{-- Receipt Footer --}}
        <div class="px-6 py-4 bg-slate-50/70 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-700/70 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-400 dark:text-slate-500">
            <span>Generated by {{ $siteName }} • Keep this receipt for your records.</span>
            <button type="button" onclick="copyText(@js($whatsappMessage), this)"
                    class="print:hidden font-semibold text-vtu-primary hover:underline">
                Copy Full Credentials
            </button>
        </div>
    </div>

</div>
@endsection

@section('scripts')
<script>
function copyText(text, btn) {
    navigator.clipboard.writeText(text).then(() => {
        if (!btn) return;
        const orig = btn.innerHTML;
        btn.dataset.orig = orig;
        btn.textContent = 'Copied!';
        setTimeout(() => {
            btn.innerHTML = btn.dataset.orig || orig;
        }, 1500);
    }).catch(() => {});
}
</script>
@endsection
