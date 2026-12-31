{{-- Shared Gemini Markdown Renderer & Quick-Ask Slide-Over Drawer (Super Admin only) --}}
<div id="gemini-drawer-backdrop"
     onclick="closeGeminiDrawer()"
     class="fixed inset-0 z-40 hidden bg-slate-950/40 backdrop-blur-[2px] transition-opacity"></div>

<aside id="gemini-drawer"
       class="fixed inset-y-0 right-0 z-50 w-full max-w-md translate-x-full transition-transform duration-200 ease-out flex flex-col bg-white dark:bg-[#131314] border-l border-slate-200 dark:border-slate-800 shadow-2xl">
    {{-- Header --}}
    <div class="flex items-center justify-between px-4 py-3 border-b border-slate-200/80 dark:border-slate-800 bg-[#f8fafd] dark:bg-[#1e1f20]">
        <div class="flex items-center gap-2.5 min-w-0">
            <svg class="h-5 w-5 flex-shrink-0" viewBox="0 0 24 24" fill="none">
                <defs>
                    <linearGradient id="geminiGradDrawer" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#4285F4"/>
                        <stop offset="50%" stop-color="#9B72CB"/>
                        <stop offset="100%" stop-color="#D96570"/>
                    </linearGradient>
                </defs>
                <path d="M12 2C12 7.52 16.48 12 22 12C16.48 12 12 16.48 12 22C12 16.48 7.52 12 2 12C7.52 12 12 7.52 12 2Z" fill="url(#geminiGradDrawer)"/>
            </svg>
            <div class="min-w-0">
                <div class="flex items-center gap-1.5">
                    <span class="text-sm font-semibold text-slate-800 dark:text-slate-100 truncate">{{ $siteName }} AI</span>
                    <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded-full bg-indigo-50 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300">Read-Only</span>
                </div>
                <select id="gemini-drawer-model" class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 bg-transparent focus:outline-none cursor-pointer">
                    @foreach(\App\Services\GeminiAssistantService::AVAILABLE_MODELS as $mKey => $mLabel)
                    <option value="{{ $mKey }}" class="dark:bg-slate-900" {{ \App\Services\GeminiAssistantService::resolveModel() === $mKey ? 'selected' : '' }}>{{ $mLabel }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="flex items-center gap-1">
            <button type="button" onclick="geminiDrawerNewChat()" title="New Chat"
                    class="p-2 rounded-lg text-slate-500 hover:bg-slate-200/70 dark:text-slate-400 dark:hover:bg-slate-800 transition-colors">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            </button>
            <a id="gemini-drawer-expand-link" href="{{ route('admin.gemini') }}" title="Open Full {{ $siteName }} AI Workspace"
               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-500/10 transition-colors">
                Full UI
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
            </a>
            <button type="button" onclick="closeGeminiDrawer()" title="Close"
                    class="p-2 rounded-lg text-slate-500 hover:bg-slate-200/70 dark:text-slate-400 dark:hover:bg-slate-800 transition-colors">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </div>

    {{-- Messages --}}
    <div id="gemini-drawer-messages" class="flex-1 overflow-y-auto px-4 py-4 space-y-4">
        <div id="gemini-drawer-empty" class="h-full flex flex-col items-center justify-center text-center px-3 py-8">
            <svg class="h-9 w-9 mb-3" viewBox="0 0 24 24" fill="none">
                <path d="M12 2C12 7.52 16.48 12 22 12C16.48 12 12 16.48 12 22C12 16.48 7.52 12 2 12C7.52 12 12 7.52 12 2Z" fill="url(#geminiGradDrawer)"/>
            </svg>
            <h3 class="text-lg font-semibold bg-gradient-to-r from-[#4285F4] via-[#9B72CB] to-[#D96570] bg-clip-text text-transparent">
                Ask {{ $siteName }} AI anything
            </h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-xs">
                Query live users, wallet balances, service transactions, pending funding, API logs, or plans from any admin screen.
            </p>
            <div class="mt-5 w-full space-y-2 text-left">
                @foreach([
                    "Today's revenue and transaction summary",
                    "List all pending funding requests",
                    "Show today's failed API logs by provider",
                    "Who are the top 5 users by spending?"
                ] as $chip)
                <button type="button" onclick="geminiDrawerQuickAsk({{ json_encode($chip) }})"
                        class="w-full px-3.5 py-2.5 text-xs text-left rounded-xl bg-[#f0f4f9] hover:bg-[#e3eaf3] dark:bg-[#1e1f20] dark:hover:bg-[#282a2c] text-slate-700 dark:text-slate-200 transition-colors">
                    {{ $chip }}
                </button>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Composer --}}
    <div class="p-3 border-t border-slate-200/80 dark:border-slate-800 bg-white dark:bg-[#131314]">
        <div class="flex items-end gap-2 px-3.5 py-2.5 rounded-3xl bg-[#f0f4f9] dark:bg-[#1e1f20] border border-transparent focus-within:border-indigo-400/60">
            <textarea id="gemini-drawer-input"
                      rows="1"
                      placeholder="Ask about users, revenue, logs..."
                      class="flex-1 resize-none bg-transparent text-sm text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none max-h-32"></textarea>
            <button type="button" id="gemini-drawer-send" onclick="sendGeminiDrawerPrompt()"
                    class="h-8 w-8 flex-shrink-0 rounded-full flex items-center justify-center bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 hover:opacity-90 disabled:opacity-40 transition-opacity">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M12 5l7 7-7 7"/></svg>
            </button>
        </div>
    </div>
</aside>

<style>
    .gemini-md { overflow-wrap: anywhere; }
    .gemini-md p { margin-bottom: 0.65rem; line-height: 1.68; }
    .gemini-md p:last-child { margin-bottom: 0; }
    .gemini-md h1, .gemini-md h2, .gemini-md h3, .gemini-md h4, .gemini-md h5, .gemini-md h6 { font-weight: 700; margin: 1rem 0 0.45rem; line-height: 1.35; }
    .gemini-md h1 { font-size: 1.2rem; }
    .gemini-md h2 { font-size: 1.08rem; }
    .gemini-md h3 { font-size: 0.98rem; }
    .gemini-md h4 { font-size: 0.93rem; }
    .gemini-md h5, .gemini-md h6 { font-size: 0.88rem; }
    .gemini-md hr { border: 0; border-top: 1px solid rgba(148, 163, 184, 0.32); margin: 0.95rem 0; }
    .gemini-md blockquote { border-left: 3px solid rgba(99, 102, 241, 0.55); padding: 0.25rem 0 0.25rem 0.85rem; margin: 0.65rem 0; color: rgba(100, 116, 139, 1); font-style: italic; }
    .dark .gemini-md blockquote { color: rgba(148, 163, 184, 1); }
    .gemini-md ul { list-style: disc; padding-left: 1.35rem; margin-bottom: 0.65rem; }
    .gemini-md ol { list-style: decimal; padding-left: 1.35rem; margin-bottom: 0.65rem; }
    .gemini-md li { margin-bottom: 0.28rem; line-height: 1.58; }
    .gemini-md strong { font-weight: 600; }
    .gemini-md a { color: #4f46e5; text-decoration: underline; text-underline-offset: 2px; }
    .dark .gemini-md a { color: #818cf8; }
    .gemini-md code { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.82em; padding: 0.12rem 0.35rem; border-radius: 0.35rem; background: rgba(148, 163, 184, 0.18); word-break: break-word; }
    .gemini-md pre { background: #0f172a; color: #e2e8f0; padding: 0.85rem 1rem; border-radius: 0.75rem; overflow-x: auto; margin: 0.65rem 0; font-size: 0.8rem; max-width: 100%; }
    .gemini-md pre code { background: transparent; padding: 0; color: inherit; word-break: normal; }
    .gemini-md table { width: 100%; max-width: 100%; border-collapse: collapse; margin: 0.75rem 0; font-size: 0.82rem; display: block; overflow-x: auto; }
    .gemini-md th, .gemini-md td { border: 1px solid rgba(148, 163, 184, 0.28); padding: 0.45rem 0.65rem; text-align: left; white-space: nowrap; }
    .gemini-md th { background: rgba(148, 163, 184, 0.12); font-weight: 600; }
    .gemini-shimmer {
        background: linear-gradient(90deg, rgba(66,133,244,0.22), rgba(155,114,203,0.42), rgba(66,133,244,0.22));
        background-size: 200% 100%;
        animation: geminiShimmer 1.4s infinite linear;
    }
    @keyframes geminiShimmer { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }
</style>

<script>
    window.GeminiHelper = (function() {
        function escapeHtml(text) {
            return String(text || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function isSafeUrl(url) {
            const u = String(url || '').trim();
            return /^https?:\/\//i.test(u) || u.startsWith('/');
        }

        function formatInline(line) {
            const inlineCodes = [];
            let raw = String(line || '').replace(/`([^`]+)`/g, function(_, code) {
                const idx = inlineCodes.length;
                inlineCodes.push('<code>' + escapeHtml(code) + '</code>');
                return '@@INLINECODE_' + idx + '@@';
            });

            let s = escapeHtml(raw);
            s = s.replace(/\[([^\]]+)\]\(([^)]+)\)/g, function(_, label, url) {
                if (!isSafeUrl(url)) return label;
                return '<a href="' + escapeHtml(url.trim()) + '" target="_blank" rel="noopener noreferrer">' + label + '</a>';
            });
            s = s.replace(/\*\*\*([^*]+)\*\*\*/g, '<strong><em>$1</em></strong>');
            s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
            s = s.replace(/__([^_]+)__/g, '<strong>$1</strong>');
            s = s.replace(/~~([^~]+)~~/g, '<del>$1</del>');
            s = s.replace(/(^|[^\*])\*([^*\n]+)\*(?!\*)/g, '$1<em>$2</em>');
            s = s.replace(/@@INLINECODE_(\d+)@@/g, function(_, idx) {
                return inlineCodes[parseInt(idx, 10)] || '';
            });
            return s;
        }

        function isHorizontalRule(line) {
            return /^\s*(?:-{3,}|\*{3,}|_{3,}|={3,}|(?:-\s+){2,}-|(?:\*\s+){2,}\*|(?:_\s+){2,}_)\s*$/.test(line);
        }

        function renderMarkdown(md) {
            if (!md) return '';
            const codeBlocks = [];
            let text = String(md).replace(/\r\n?/g, '\n');

            text = text.replace(/^\s*```([a-zA-Z0-9_-]*)[ \t]*\n?([\s\S]*?)```\s*$/gm, function(_, lang, code) {
                const idx = codeBlocks.length;
                codeBlocks.push('<pre><code>' + escapeHtml(code.trimEnd()) + '</code></pre>');
                return '\n@@CODEBLOCK_' + idx + '@@\n';
            });
            text = text.replace(/```([a-zA-Z0-9_-]*)[ \t]*\n?([\s\S]*?)```/g, function(_, lang, code) {
                const idx = codeBlocks.length;
                codeBlocks.push('<pre><code>' + escapeHtml(code.trimEnd()) + '</code></pre>');
                return '\n@@CODEBLOCK_' + idx + '@@\n';
            });

            const lines = text.split('\n');
            const out = [];
            let i = 0;

            while (i < lines.length) {
                const line = lines[i];

                if (line.trim() === '') {
                    i++;
                    continue;
                }

                const cbMatch = line.trim().match(/^@@CODEBLOCK_(\d+)@@$/);
                if (cbMatch) {
                    out.push(codeBlocks[parseInt(cbMatch[1], 10)]);
                    i++;
                    continue;
                }

                // Horizontal rule (---, ----, ***, ___)
                if (isHorizontalRule(line)) {
                    out.push('<hr>');
                    i++;
                    continue;
                }

                // Headings (# to ######)
                const hMatch = line.match(/^\s*(#{1,6})\s+(.+?)\s*#*\s*$/);
                if (hMatch) {
                    const lvl = hMatch[1].length;
                    out.push('<h' + lvl + '>' + formatInline(hMatch[2]) + '</h' + lvl + '>');
                    i++;
                    continue;
                }

                // Markdown table
                if (line.includes('|') && i + 1 < lines.length && /^\s*\|?[\s:-]+\|[\s|:-]*$/.test(lines[i + 1])) {
                    const splitRow = (r) => r.trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map(c => c.trim());
                    const headers = splitRow(line);
                    i += 2;
                    let table = '<table><thead><tr>' + headers.map(h => '<th>' + formatInline(h) + '</th>').join('') + '</tr></thead><tbody>';
                    while (i < lines.length && lines[i].includes('|') && lines[i].trim() !== '' && !isHorizontalRule(lines[i])) {
                        const cells = splitRow(lines[i]);
                        table += '<tr>' + cells.map(c => '<td>' + formatInline(c) + '</td>').join('') + '</tr>';
                        i++;
                    }
                    table += '</tbody></table>';
                    out.push(table);
                    continue;
                }

                // Blockquotes (> ...)
                if (/^\s*>\s?/.test(line)) {
                    const quoteLines = [];
                    while (i < lines.length && /^\s*>\s?/.test(lines[i])) {
                        quoteLines.push(formatInline(lines[i].replace(/^\s*>\s?/, '')));
                        i++;
                    }
                    out.push('<blockquote>' + quoteLines.join('<br>') + '</blockquote>');
                    continue;
                }

                // Unordered list
                if (/^\s*[-*+•]\s+/.test(line)) {
                    let ul = '<ul>';
                    while (i < lines.length && /^\s*[-*+•]\s+/.test(lines[i]) && !isHorizontalRule(lines[i])) {
                        ul += '<li>' + formatInline(lines[i].replace(/^\s*[-*+•]\s+/, '')) + '</li>';
                        i++;
                    }
                    ul += '</ul>';
                    out.push(ul);
                    continue;
                }

                // Ordered list
                if (/^\s*\d+[.)]\s+/.test(line)) {
                    let ol = '<ol>';
                    while (i < lines.length && /^\s*\d+[.)]\s+/.test(lines[i])) {
                        ol += '<li>' + formatInline(lines[i].replace(/^\s*\d+[.)]\s+/, '')) + '</li>';
                        i++;
                    }
                    ol += '</ol>';
                    out.push(ol);
                    continue;
                }

                // Paragraph
                const para = [];
                while (
                    i < lines.length &&
                    lines[i].trim() !== '' &&
                    !isHorizontalRule(lines[i]) &&
                    !/^\s*(#{1,6})\s+/.test(lines[i]) &&
                    !/^\s*>\s?/.test(lines[i]) &&
                    !/^\s*[-*+•]\s+/.test(lines[i]) &&
                    !/^\s*\d+[.)]\s+/.test(lines[i]) &&
                    !/^@@CODEBLOCK_\d+@@$/.test(lines[i].trim()) &&
                    !(lines[i].includes('|') && i + 1 < lines.length && /^\s*\|?[\s:-]+\|/.test(lines[i + 1]))
                ) {
                    para.push(formatInline(lines[i]));
                    i++;
                }
                if (para.length) {
                    out.push('<p>' + para.join('<br>') + '</p>');
                }
            }

            return out.join('');
        }

        function toolBadgesHtml(tools) {
            if (!Array.isArray(tools) || tools.length === 0) return '';
            const labels = tools.map(t => '<span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">' + escapeHtml(t) + '</span>').join('');
            return '<div class="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex flex-wrap items-center gap-1.5">' +
                '<span class="text-[10px] font-medium text-slate-400">Queried:</span>' + labels + '</div>';
        }

        return { escapeHtml, renderMarkdown, toolBadgesHtml };
    })();

    (function() {
        let drawerConversationId = null;
        let drawerBusy = false;

        window.openGeminiDrawer = function() {
            document.getElementById('gemini-drawer-backdrop').classList.remove('hidden');
            document.getElementById('gemini-drawer').classList.remove('translate-x-full');
            setTimeout(() => document.getElementById('gemini-drawer-input')?.focus(), 180);
        };

        window.closeGeminiDrawer = function() {
            document.getElementById('gemini-drawer').classList.add('translate-x-full');
            document.getElementById('gemini-drawer-backdrop').classList.add('hidden');
        };

        window.geminiDrawerNewChat = function() {
            drawerConversationId = null;
            document.getElementById('gemini-drawer-expand-link').href = '{{ route('admin.gemini') }}';
            const box = document.getElementById('gemini-drawer-messages');
            box.querySelectorAll('.drawer-msg').forEach(el => el.remove());
            document.getElementById('gemini-drawer-empty').classList.remove('hidden');
        };

        window.geminiDrawerQuickAsk = function(prompt) {
            const input = document.getElementById('gemini-drawer-input');
            input.value = prompt;
            sendGeminiDrawerPrompt();
        };

        function appendDrawerMessage(role, content, toolsUsed) {
            document.getElementById('gemini-drawer-empty')?.classList.add('hidden');
            const box = document.getElementById('gemini-drawer-messages');
            const wrap = document.createElement('div');
            wrap.className = 'drawer-msg ' + (role === 'user' ? 'flex justify-end' : 'flex items-start gap-2.5');

            if (role === 'user') {
                wrap.innerHTML = '<div class="max-w-[85%] px-4 py-2.5 rounded-3xl bg-[#e9eef6] dark:bg-[#282a2c] text-sm text-slate-800 dark:text-slate-100 whitespace-pre-wrap">' +
                    window.GeminiHelper.escapeHtml(content) + '</div>';
            } else {
                wrap.innerHTML =
                    '<div class="h-6 w-6 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5 bg-indigo-50 dark:bg-indigo-500/15">' +
                        '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none"><path d="M12 2C12 7.52 16.48 12 22 12C16.48 12 12 16.48 12 22C12 16.48 7.52 12 2 12C7.52 12 12 7.52 12 2Z" fill="url(#geminiGradDrawer)"/></svg>' +
                    '</div>' +
                    '<div class="min-w-0 flex-1 text-sm text-slate-800 dark:text-slate-100 gemini-md">' +
                        window.GeminiHelper.renderMarkdown(content) +
                        window.GeminiHelper.toolBadgesHtml(toolsUsed) +
                    '</div>';
            }
            box.appendChild(wrap);
            box.scrollTop = box.scrollHeight;
            return wrap;
        }

        window.sendGeminiDrawerPrompt = async function() {
            if (drawerBusy) return;
            const input = document.getElementById('gemini-drawer-input');
            const sendBtn = document.getElementById('gemini-drawer-send');
            const prompt = (input.value || '').trim();
            if (!prompt) return;

            drawerBusy = true;
            sendBtn.disabled = true;
            input.value = '';
            input.style.height = 'auto';

            appendDrawerMessage('user', prompt);

            const box = document.getElementById('gemini-drawer-messages');
            const loader = document.createElement('div');
            loader.className = 'drawer-msg flex items-start gap-2.5';
            loader.innerHTML =
                '<div class="h-6 w-6 rounded-full flex items-center justify-center flex-shrink-0 bg-indigo-50 dark:bg-indigo-500/15 animate-pulse">' +
                    '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none"><path d="M12 2C12 7.52 16.48 12 22 12C16.48 12 12 16.48 12 22C12 16.48 7.52 12 2 12C7.52 12 12 7.52 12 2Z" fill="url(#geminiGradDrawer)"/></svg>' +
                '</div>' +
                '<div class="flex-1 space-y-2 py-1">' +
                    '<div class="h-3 rounded-full gemini-shimmer w-11/12"></div>' +
                    '<div class="h-3 rounded-full gemini-shimmer w-4/5"></div>' +
                    '<div class="h-3 rounded-full gemini-shimmer w-2/3"></div>' +
                '</div>';
            box.appendChild(loader);
            box.scrollTop = box.scrollHeight;

            try {
                const res = await fetch('{{ route('admin.gemini.ask') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        prompt: prompt,
                        conversation_id: drawerConversationId,
                        model: document.getElementById('gemini-drawer-model').value
                    })
                });
                const data = await res.json();
                loader.remove();

                if (!res.ok || !data.success) {
                    appendDrawerMessage('model', '**Error:** ' + (data.message || @json('Unable to query ' . $siteName . ' AI right now.')), []);
                } else {
                    drawerConversationId = data.conversation.id;
                    document.getElementById('gemini-drawer-expand-link').href = '{{ route('admin.gemini') }}?c=' + drawerConversationId;
                    appendDrawerMessage('model', data.assistant_message.content, data.assistant_message.tools_used);
                }
            } catch (err) {
                loader.remove();
                appendDrawerMessage('model', '**Error:** ' + @json('Network error while contacting ' . $siteName . ' AI.'), []);
            } finally {
                drawerBusy = false;
                sendBtn.disabled = false;
                input.focus();
            }
        };

        const drawerTextarea = document.getElementById('gemini-drawer-input');
        if (drawerTextarea) {
            drawerTextarea.addEventListener('input', function() {
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight, 128) + 'px';
            });
            drawerTextarea.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    sendGeminiDrawerPrompt();
                }
            });
        }
    })();
</script>
