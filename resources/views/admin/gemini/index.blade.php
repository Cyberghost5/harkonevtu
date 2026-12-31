@extends('layouts.admin')

@section('title', ($siteName ?? 'System') . ' AI')

@section('content')
@php
    $firstName = explode(' ', trim(auth()->user()->name ?: 'Admin'))[0];
    $starterPrompts = [
        [
            'icon'  => 'revenue',
            'title' => "Today's Revenue & Sales",
            'desc'  => 'Breakdown of successful vs failed transactions by service',
            'query' => "Give me a full summary of today's revenue, transaction counts by service type, and any failures.",
        ],
        [
            'icon'  => 'funding',
            'title' => 'Pending Funding Queue',
            'desc'  => 'Check unreviewed manual bank deposits & airtime-to-cash',
            'query' => 'List all pending manual funding requests and pending airtime-to-cash requests with user details.',
        ],
        [
            'icon'  => 'logs',
            'title' => 'API Provider Health',
            'desc'  => 'Success rates, latency, and recent errors across gateways',
            'query' => 'Analyze recent external API logs by provider (success rate, average latency, and recent error responses).',
        ],
        [
            'icon'  => 'users',
            'title' => 'Top Customers & Wallets',
            'desc'  => 'Highest spending users and total customer wallet liability',
            'query' => 'Who are the top 10 users by total spent, and what is the total customer wallet balance on the platform?',
        ],
    ];
@endphp

<div class="relative h-[calc(100vh-7.5rem)] min-h-[500px] rounded-2xl overflow-hidden flex border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#131314] shadow-sm">

    {{-- Mobile Backdrop when Sidebar Drawer is Open --}}
    <div id="gemini-sidebar-backdrop"
         onclick="closeGeminiSidebar()"
         class="absolute inset-0 z-20 hidden bg-slate-950/40 backdrop-blur-[1px] md:hidden"></div>

    {{-- ── Left Gemini History Sidebar (Hidden by default on mobile; overlay on toggle) ── --}}
    <aside id="gemini-sidebar" class="hidden md:flex md:static md:w-64 lg:w-72 flex-shrink-0 flex-col bg-[#f0f4f9] dark:bg-[#1e1f20] border-r border-slate-200/80 dark:border-slate-800 transition-all duration-200">
        <div class="p-3.5">
            <button type="button" onclick="startNewChat()"
                    class="w-full inline-flex items-center gap-2.5 px-4 py-2.5 rounded-full text-sm font-medium bg-[#dde3ea] hover:bg-[#d3dbe5] dark:bg-[#282a2c] dark:hover:bg-[#333537] text-slate-800 dark:text-slate-100 transition-colors">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                New chat
            </button>
        </div>

        <div class="px-4 pt-1 pb-2">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Recent</span>
        </div>

        <div id="gemini-history-list" class="flex-1 overflow-y-auto px-2.5 space-y-1">
            @forelse($conversations as $conv)
            <div class="gemini-conv-item group flex items-center gap-1 rounded-full px-3 py-2 text-sm cursor-pointer transition-colors {{ ($activeConversation?->id === $conv->id) ? 'bg-[#d3e3fd] text-[#041e49] dark:bg-[#004a77] dark:text-[#c2e7ff] font-medium' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-[#282a2c]' }}"
                 data-id="{{ $conv->id }}"
                 onclick="loadConversation({{ $conv->id }})">
                <svg class="h-3.5 w-3.5 flex-shrink-0 opacity-70" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
                <span class="conv-title flex-1 truncate text-xs">{{ $conv->title }}</span>
                <button type="button" onclick="event.stopPropagation(); renameConversation({{ $conv->id }})" title="Rename"
                        class="md:opacity-0 md:group-hover:opacity-100 p-1 rounded-full hover:bg-black/10 dark:hover:bg-white/10 transition-opacity">
                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536M9 11l6.232-6.232a2.5 2.5 0 113.536 3.536L12.536 14.5H9V11z"/></svg>
                </button>
                <button type="button" onclick="event.stopPropagation(); deleteConversation({{ $conv->id }})" title="Delete"
                        class="md:opacity-0 md:group-hover:opacity-100 p-1 rounded-full hover:bg-red-500/15 text-red-500 transition-opacity">
                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4h6v3"/></svg>
                </button>
            </div>
            @empty
            <p id="gemini-no-history" class="px-3 py-4 text-xs text-slate-400 dark:text-slate-500 italic">No conversations yet.</p>
            @endforelse
        </div>

        <div class="p-3 border-t border-slate-200/80 dark:border-slate-800 space-y-2">
            @if(!$isConfigured || !$isEnabled)
            <a href="{{ route('admin.settings.api-keys') }}"
               class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-medium bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:border-amber-500/20">
                <span>{{ !$isEnabled ? $siteName . ' AI Disabled' : 'API Key Needed' }}</span>
                <span class="underline">Configure &rarr;</span>
            </a>
            @else
            <a href="{{ route('admin.settings.api-keys') }}"
               class="flex items-center justify-between px-3 py-2 rounded-xl text-xs text-slate-600 dark:text-slate-300 hover:bg-slate-200/60 dark:hover:bg-[#282a2c] transition-colors">
                <span class="flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                    API Key Active
                </span>
                <span class="text-[11px] text-slate-400">Settings</span>
            </a>
            @endif
        </div>
    </aside>

    {{-- ── Main Gemini Canvas ───────────────────────────────────────────────── --}}
    <section class="flex-1 flex flex-col min-w-0 bg-white dark:bg-[#131314]">

        {{-- Top Bar --}}
        <div class="flex items-center justify-between gap-2 px-3 sm:px-6 py-2.5 sm:py-3 border-b border-slate-100 dark:border-slate-800/80">
            <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                <button type="button" onclick="toggleGeminiSidebar()" title="Toggle sidebar"
                        class="p-2 flex-shrink-0 rounded-full text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-[#282a2c] transition-colors">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="flex items-center gap-1.5 sm:gap-2 flex-shrink-0">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none">
                        <defs>
                            <linearGradient id="geminiGradMain" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#4285F4"/>
                                <stop offset="50%" stop-color="#9B72CB"/>
                                <stop offset="100%" stop-color="#D96570"/>
                            </linearGradient>
                        </defs>
                        <path d="M12 2C12 7.52 16.48 12 22 12C16.48 12 12 16.48 12 22C12 16.48 7.52 12 2 12C7.52 12 12 7.52 12 2Z" fill="url(#geminiGradMain)"/>
                    </svg>
                    <span class="text-base sm:text-lg font-semibold text-slate-800 dark:text-slate-100 tracking-tight truncate">{{ $siteName }} AI</span>
                </div>
                <select id="gemini-model-select"
                        class="ml-0.5 sm:ml-1 max-w-[145px] sm:max-w-none truncate px-2.5 sm:px-3 py-1 rounded-full text-xs font-medium bg-[#f0f4f9] dark:bg-[#1e1f20] text-slate-700 dark:text-slate-200 border border-slate-200/70 dark:border-slate-700 focus:outline-none cursor-pointer">
                    @php $selectedModel = $activeConversation?->model ?: $defaultModel; @endphp
                    @foreach($models as $mKey => $mLabel)
                    <option value="{{ $mKey }}" class="dark:bg-slate-900" {{ $selectedModel === $mKey ? 'selected' : '' }}>{{ $mLabel }}</option>
                    @endforeach
                </select>
            </div>
            <span class="hidden sm:inline-flex flex-shrink-0 items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                Super Admin Read-Only
            </span>
        </div>

        {{-- Chat Scroll Area --}}
        <div id="gemini-chat-scroll" class="flex-1 overflow-y-auto px-3 sm:px-6 py-4 sm:py-6">
            <div class="max-w-3xl mx-auto h-full flex flex-col">

                {{-- Welcome Screen --}}
                <div id="gemini-welcome" class="{{ $activeConversation && $activeConversation->messages->isNotEmpty() ? 'hidden' : '' }} my-auto py-8">
                    <div class="mb-8">
                        <div class="inline-flex items-center gap-2 mb-3">
                            <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none">
                                <path d="M12 2C12 7.52 16.48 12 22 12C16.48 12 12 16.48 12 22C12 16.48 7.52 12 2 12C7.52 12 12 7.52 12 2Z" fill="url(#geminiGradMain)"/>
                            </svg>
                        </div>
                        <h1 class="text-3xl sm:text-4xl font-semibold tracking-tight bg-gradient-to-r from-[#4285F4] via-[#9B72CB] to-[#D96570] bg-clip-text text-transparent">
                            Hello, {{ $firstName }}
                        </h1>
                        <p class="text-lg sm:text-xl text-slate-400 dark:text-slate-500 font-medium mt-1">
                            What would you like to query on the system today?
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach($starterPrompts as $sp)
                        <button type="button" onclick="useStarterPrompt({{ json_encode($sp['query']) }})"
                                class="text-left p-4 rounded-2xl bg-[#f0f4f9] hover:bg-[#e3eaf3] dark:bg-[#1e1f20] dark:hover:bg-[#282a2c] transition-colors flex flex-col justify-between min-h-[104px]">
                            <div>
                                <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $sp['title'] }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ $sp['desc'] }}</p>
                            </div>
                            <span class="mt-3 self-end inline-flex items-center justify-center h-7 w-7 rounded-full bg-white dark:bg-[#131314] text-slate-600 dark:text-slate-300 shadow-sm">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                            </span>
                        </button>
                        @endforeach
                    </div>
                </div>

                {{-- Messages Container --}}
                <div id="gemini-messages" class="space-y-6 pb-4">
                    @if($activeConversation)
                        @foreach($activeConversation->messages as $msg)
                            @if($msg->role === 'user')
                            <div class="flex justify-end">
                                <div class="max-w-[82%] px-5 py-3 rounded-3xl bg-[#e9eef6] dark:bg-[#282a2c] text-sm sm:text-[15px] text-slate-800 dark:text-slate-100 whitespace-pre-wrap leading-relaxed">{{ $msg->content }}</div>
                            </div>
                            @else
                            <div class="flex items-start gap-3.5">
                                <div class="h-8 w-8 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5 bg-indigo-50 dark:bg-indigo-500/15">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M12 2C12 7.52 16.48 12 22 12C16.48 12 12 16.48 12 22C12 16.48 7.52 12 2 12C7.52 12 12 7.52 12 2Z" fill="url(#geminiGradMain)"/></svg>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="gemini-md text-sm sm:text-[15px] text-slate-800 dark:text-slate-100 server-rendered-md" data-raw="{{ base64_encode($msg->content) }}"></div>
                                    @if(!empty($msg->tools_used))
                                    <div class="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex flex-wrap items-center gap-1.5">
                                        <span class="text-[10px] font-medium text-slate-400">Queried:</span>
                                        @foreach($msg->tools_used as $toolName)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">{{ $toolName }}</span>
                                        @endforeach
                                    </div>
                                    @endif
                                    <div class="mt-2 flex items-center gap-2">
                                        <button type="button" onclick="copyTextB64({{ json_encode(base64_encode($msg->content)) }}, this)"
                                                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[11px] text-slate-400 hover:text-slate-700 hover:bg-slate-100 dark:hover:text-slate-200 dark:hover:bg-[#282a2c] transition-colors">
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                            Copy
                                        </button>
                                    </div>
                                </div>
                            </div>
                            @endif
                        @endforeach
                    @endif
                </div>

            </div>
        </div>

        {{-- Floating Gemini Composer --}}
        <div class="px-4 sm:px-6 pb-4 pt-2 bg-white dark:bg-[#131314]">
            <div class="max-w-3xl mx-auto">
                <div class="flex items-end gap-3 px-4 py-3 rounded-3xl bg-[#f0f4f9] dark:bg-[#1e1f20] border border-transparent focus-within:border-indigo-400/60 transition-colors">
                    <textarea id="gemini-prompt-input"
                              rows="1"
                              placeholder="Ask {{ $siteName }} AI anything about users, revenue, transactions, API logs, or settings..."
                              class="flex-1 resize-none bg-transparent text-sm sm:text-[15px] text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none max-h-44">{{ $initialPrompt }}</textarea>
                    <button type="button" id="gemini-send-btn" onclick="submitGeminiPrompt()"
                            class="h-9 w-9 flex-shrink-0 rounded-full flex items-center justify-center bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 hover:opacity-90 disabled:opacity-40 transition-opacity">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M12 5l7 7-7 7"/></svg>
                    </button>
                </div>
                <p class="mt-2 text-center text-[11px] text-slate-400 dark:text-slate-500">
                    {{ $siteName }} AI operates in read-only mode across live system data. Double-check critical financial reports directly.
                </p>
            </div>
        </div>

    </section>
</div>
@endsection

@section('scripts')
<script>
    let activeConversationId = {{ $activeConversation ? $activeConversation->id : 'null' }};
    let isSubmitting = false;

    const csrfToken = '{{ csrf_token() }}';
    const routes = {
        ask: '{{ route('admin.gemini.ask') }}',
        showBase: '{{ url('admin/gemini/conversations') }}',
    };

    function decodeBase64Utf8(b64) {
        const bin = atob(b64);
        const bytes = Uint8Array.from(bin, c => c.charCodeAt(0));
        return new TextDecoder().decode(bytes);
    }

    function encodeBase64Utf8(str) {
        const bytes = new TextEncoder().encode(str || '');
        let bin = '';
        bytes.forEach(b => { bin += String.fromCharCode(b); });
        return btoa(bin);
    }

    document.querySelectorAll('.server-rendered-md').forEach(el => {
        const raw = decodeBase64Utf8(el.dataset.raw || '');
        el.innerHTML = window.GeminiHelper.renderMarkdown(raw);
    });

    function scrollChatBottom() {
        const sc = document.getElementById('gemini-chat-scroll');
        if (sc) sc.scrollTop = sc.scrollHeight;
    }
    scrollChatBottom();

    window.openGeminiSidebar = function() {
        const sb = document.getElementById('gemini-sidebar');
        const bd = document.getElementById('gemini-sidebar-backdrop');
        if (!sb) return;
        sb.classList.remove('hidden', 'md:hidden');
        sb.classList.add('flex', 'absolute', 'inset-y-0', 'left-0', 'z-30', 'w-72', 'shadow-2xl');
        bd?.classList.remove('hidden');
    };

    window.closeGeminiSidebar = function() {
        const sb = document.getElementById('gemini-sidebar');
        const bd = document.getElementById('gemini-sidebar-backdrop');
        if (!sb) return;
        sb.classList.add('hidden');
        sb.classList.remove('flex', 'absolute', 'inset-y-0', 'left-0', 'z-30', 'w-72', 'shadow-2xl');
        bd?.classList.add('hidden');
    };

    window.toggleGeminiSidebar = function() {
        const sb = document.getElementById('gemini-sidebar');
        if (!sb) return;
        if (window.innerWidth < 768) {
            if (sb.classList.contains('hidden')) {
                window.openGeminiSidebar();
            } else {
                window.closeGeminiSidebar();
            }
        } else {
            sb.classList.toggle('md:hidden');
        }
    };

    window.startNewChat = function() {
        activeConversationId = null;
        document.getElementById('gemini-messages').innerHTML = '';
        document.getElementById('gemini-welcome').classList.remove('hidden');
        document.querySelectorAll('.gemini-conv-item').forEach(el => {
            el.classList.remove('bg-[#d3e3fd]', 'text-[#041e49]', 'dark:bg-[#004a77]', 'dark:text-[#c2e7ff]', 'font-medium');
            el.classList.add('text-slate-700', 'dark:text-slate-300');
        });
        if (window.innerWidth < 768) window.closeGeminiSidebar();
        document.getElementById('gemini-prompt-input').focus();
    };

    window.useStarterPrompt = function(text) {
        const input = document.getElementById('gemini-prompt-input');
        input.value = text;
        submitGeminiPrompt();
    };

    window.copyTextB64 = function(b64, btn) {
        const raw = decodeBase64Utf8(b64);
        navigator.clipboard?.writeText(raw).then(() => {
            const orig = btn.innerHTML;
            btn.textContent = 'Copied ✓';
            setTimeout(() => { btn.innerHTML = orig; }, 1600);
        });
    };

    function appendMessage(role, content, toolsUsed) {
        document.getElementById('gemini-welcome').classList.add('hidden');
        const list = document.getElementById('gemini-messages');
        const row  = document.createElement('div');

        if (role === 'user') {
            row.className = 'flex justify-end';
            row.innerHTML = '<div class="max-w-[82%] px-5 py-3 rounded-3xl bg-[#e9eef6] dark:bg-[#282a2c] text-sm sm:text-[15px] text-slate-800 dark:text-slate-100 whitespace-pre-wrap leading-relaxed">' +
                window.GeminiHelper.escapeHtml(content) + '</div>';
        } else {
            const b64 = encodeBase64Utf8(content);
            row.className = 'flex items-start gap-3.5';
            row.innerHTML =
                '<div class="h-8 w-8 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5 bg-indigo-50 dark:bg-indigo-500/15">' +
                    '<svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M12 2C12 7.52 16.48 12 22 12C16.48 12 12 16.48 12 22C12 16.48 7.52 12 2 12C7.52 12 12 7.52 12 2Z" fill="url(#geminiGradMain)"/></svg>' +
                '</div>' +
                '<div class="min-w-0 flex-1">' +
                    '<div class="gemini-md text-sm sm:text-[15px] text-slate-800 dark:text-slate-100">' +
                        window.GeminiHelper.renderMarkdown(content) +
                    '</div>' +
                    window.GeminiHelper.toolBadgesHtml(toolsUsed) +
                    '<div class="mt-2 flex items-center gap-2">' +
                        '<button type="button" onclick="copyTextB64(\'' + b64 + '\', this)" class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[11px] text-slate-400 hover:text-slate-700 hover:bg-slate-100 dark:hover:text-slate-200 dark:hover:bg-[#282a2c] transition-colors">' +
                            '<svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>Copy' +
                        '</button>' +
                    '</div>' +
                '</div>';
        }

        list.appendChild(row);
        scrollChatBottom();
        return row;
    }

    function prependOrActivateSidebarItem(conv) {
        document.getElementById('gemini-no-history')?.remove();
        const history = document.getElementById('gemini-history-list');
        let item = history.querySelector('.gemini-conv-item[data-id="' + conv.id + '"]');

        document.querySelectorAll('.gemini-conv-item').forEach(el => {
            el.classList.remove('bg-[#d3e3fd]', 'text-[#041e49]', 'dark:bg-[#004a77]', 'dark:text-[#c2e7ff]', 'font-medium');
            el.classList.add('text-slate-700', 'dark:text-slate-300');
        });

        if (!item) {
            item = document.createElement('div');
            item.className = 'gemini-conv-item group flex items-center gap-1 rounded-full px-3 py-2 text-sm cursor-pointer transition-colors';
            item.dataset.id = conv.id;
            item.setAttribute('onclick', 'loadConversation(' + conv.id + ')');
            item.innerHTML =
                '<svg class="h-3.5 w-3.5 flex-shrink-0 opacity-70" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>' +
                '<span class="conv-title flex-1 truncate text-xs"></span>' +
                '<button type="button" onclick="event.stopPropagation(); renameConversation(' + conv.id + ')" title="Rename" class="md:opacity-0 md:group-hover:opacity-100 p-1 rounded-full hover:bg-black/10 dark:hover:bg-white/10 transition-opacity">' +
                    '<svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536M9 11l6.232-6.232a2.5 2.5 0 113.536 3.536L12.536 14.5H9V11z"/></svg>' +
                '</button>' +
                '<button type="button" onclick="event.stopPropagation(); deleteConversation(' + conv.id + ')" title="Delete" class="md:opacity-0 md:group-hover:opacity-100 p-1 rounded-full hover:bg-red-500/15 text-red-500 transition-opacity">' +
                    '<svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4h6v3"/></svg>' +
                '</button>';
        }

        item.querySelector('.conv-title').textContent = conv.title;
        item.classList.remove('text-slate-700', 'dark:text-slate-300');
        item.classList.add('bg-[#d3e3fd]', 'text-[#041e49]', 'dark:bg-[#004a77]', 'dark:text-[#c2e7ff]', 'font-medium');
        history.prepend(item);
    }

    window.loadConversation = async function(id) {
        const res = await fetch(routes.showBase + '/' + id, { headers: { 'Accept': 'application/json' } });
        if (!res.ok) return;
        const data = await res.json();
        activeConversationId = data.conversation.id;
        document.getElementById('gemini-model-select').value = data.conversation.model || '{{ $defaultModel }}';
        document.getElementById('gemini-messages').innerHTML = '';
        if (data.messages.length === 0) {
            document.getElementById('gemini-welcome').classList.remove('hidden');
        } else {
            data.messages.forEach(m => appendMessage(m.role, m.content, m.tools_used));
        }
        prependOrActivateSidebarItem(data.conversation);
        if (window.innerWidth < 768) window.closeGeminiSidebar();
    };

    window.renameConversation = async function(id) {
        const item = document.querySelector('.gemini-conv-item[data-id="' + id + '"]');
        const curr = item ? item.querySelector('.conv-title').textContent : '';
        const next = prompt('Rename chat:', curr);
        if (!next || next.trim() === '') return;

        const res = await fetch(routes.showBase + '/' + id, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ title: next.trim() })
        });
        if (res.ok && item) {
            item.querySelector('.conv-title').textContent = next.trim();
        }
    };

    window.deleteConversation = async function(id) {
        if (!confirm('Delete this conversation?')) return;
        const res = await fetch(routes.showBase + '/' + id, {
            method: 'DELETE',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
        });
        if (res.ok) {
            document.querySelector('.gemini-conv-item[data-id="' + id + '"]')?.remove();
            if (activeConversationId === id) startNewChat();
        }
    };

    window.submitGeminiPrompt = async function() {
        if (isSubmitting) return;
        const input = document.getElementById('gemini-prompt-input');
        const btn   = document.getElementById('gemini-send-btn');
        const promptText = (input.value || '').trim();
        if (!promptText) return;

        isSubmitting = true;
        btn.disabled = true;
        input.value  = '';
        input.style.height = 'auto';

        appendMessage('user', promptText);

        const list = document.getElementById('gemini-messages');
        const loader = document.createElement('div');
        loader.className = 'flex items-start gap-3.5';
        loader.innerHTML =
            '<div class="h-8 w-8 rounded-full flex items-center justify-center flex-shrink-0 bg-indigo-50 dark:bg-indigo-500/15 animate-pulse">' +
                '<svg class="h-5 w-5" viewBox="0 0 24 24" fill="none"><path d="M12 2C12 7.52 16.48 12 22 12C16.48 12 12 16.48 12 22C12 16.48 7.52 12 2 12C7.52 12 12 7.52 12 2Z" fill="url(#geminiGradMain)"/></svg>' +
            '</div>' +
            '<div class="flex-1 space-y-2.5 pt-1">' +
                '<div class="h-3.5 rounded-full gemini-shimmer w-11/12"></div>' +
                '<div class="h-3.5 rounded-full gemini-shimmer w-4/5"></div>' +
                '<div class="h-3.5 rounded-full gemini-shimmer w-2/3"></div>' +
            '</div>';
        list.appendChild(loader);
        scrollChatBottom();

        try {
            const res = await fetch(routes.ask, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    prompt: promptText,
                    conversation_id: activeConversationId,
                    model: document.getElementById('gemini-model-select').value
                })
            });

            const data = await res.json();
            loader.remove();

            if (!res.ok || !data.success) {
                appendMessage('model', '**Error:** ' + (data.message || @json('Failed to get response from ' . $siteName . ' AI.')), []);
            } else {
                activeConversationId = data.conversation.id;
                prependOrActivateSidebarItem(data.conversation);
                appendMessage('model', data.assistant_message.content, data.assistant_message.tools_used);
            }
        } catch (err) {
            loader.remove();
            appendMessage('model', '**Error:** ' + @json('Network error while calling ' . $siteName . ' AI.'), []);
        } finally {
            isSubmitting = false;
            btn.disabled = false;
            input.focus();
        }
    };

    const mainTextarea = document.getElementById('gemini-prompt-input');
    if (mainTextarea) {
        mainTextarea.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = Math.min(this.scrollHeight, 176) + 'px';
        });
        mainTextarea.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                submitGeminiPrompt();
            }
        });
    }
</script>
@endsection
