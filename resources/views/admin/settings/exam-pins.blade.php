@extends('layouts.admin')

@section('title', 'Exam Pin Settings')
@section('heading', 'Exam Pin Settings')
@section('subheading', 'Manage exam pin types, pricing, and provider service IDs')

@section('content')

@if(session('success'))
<div class="mb-4 flex items-center gap-2 px-4 py-3 rounded-xl bg-green-50 border border-green-200 text-green-700 text-sm">
    <svg class="h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
    {{ session('success') }}
</div>
@endif
@if(session('error'))
<div class="mb-4 flex items-center gap-2 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm">
    <svg class="h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    {{ session('error') }}
</div>
@endif
@if($errors->any())
<div class="mb-4 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm">
    <ul class="list-disc list-inside space-y-0.5">
        @foreach($errors->all() as $error)
        <li>{{ $error }}</li>
        @endforeach
    </ul>
</div>
@endif

<div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

    {{-- Header --}}
    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3 flex-wrap">
        <div>
            <h3 class="text-base font-bold text-slate-800">Exam PIN Types</h3>
            <p class="text-xs text-slate-400 mt-0.5">{{ $examPins->count() }} exam PIN type(s) configured</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('admin.settings.api') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-slate-100 rounded-xl hover:bg-slate-200 transition-colors">
                API Routing
            </a>
            <button onclick="openAddModal()"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white rounded-xl shadow-sm transition-opacity hover:opacity-90"
                    style="background:{{ $themeColor }}">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                New Exam PIN
            </button>
        </div>
    </div>

    {{-- Table --}}
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-slate-50 text-xs font-semibold text-slate-500 uppercase tracking-wider">
                    <th class="px-4 py-3 text-left w-10">#</th>
                    <th class="px-4 py-3 text-left">Exam Name</th>
                    <th class="px-4 py-3 text-left">Slug</th>
                    <th class="px-4 py-3 text-right">Amount (₦)</th>
                    <th class="px-4 py-3 text-left">VTPass ID</th>
                    <th class="px-4 py-3 text-left">EasyAccess Endpoint</th>
                    <th class="px-4 py-3 text-left">PrimeBiller ID</th>
                    <th class="px-4 py-3 text-left">Payscribe ID</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-left">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($examPins as $i => $exam)
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="px-4 py-2.5 text-slate-400 text-xs">{{ $i + 1 }}</td>
                    <td class="px-4 py-2.5 font-medium text-slate-800 whitespace-nowrap">{{ $exam->name }}</td>
                    <td class="px-4 py-2.5">
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-mono font-medium bg-slate-100 text-slate-700">{{ $exam->slug }}</span>
                    </td>
                    <td class="px-4 py-2.5 text-right font-semibold text-slate-700">{{ number_format($exam->amount, 2) }}</td>
                    <td class="px-4 py-2.5 font-mono text-xs text-slate-500">{{ $exam->vtpass_service_id ?? '-' }}</td>
                    <td class="px-4 py-2.5 font-mono text-xs text-slate-500">{{ $exam->easyaccess_endpoint ?? '-' }}</td>
                    <td class="px-4 py-2.5 font-mono text-xs text-slate-500">{{ $exam->primebiller_provider_id ?? '-' }}</td>
                    <td class="px-4 py-2.5 font-mono text-xs text-slate-500">{{ $exam->payscribe_service_id ?? '-' }}</td>
                    <td class="px-4 py-2.5 text-center">
                        @if($exam->is_active)
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Active</span>
                        @else
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-600">Off</span>
                        @endif
                    </td>
                    <td class="px-4 py-2.5">
                        <div class="flex items-center gap-2">
                            <button onclick="openEditModal({{ json_encode($exam->toArray()) }})"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-blue-700 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors">
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                Edit
                            </button>
                            <form method="POST" action="{{ route('admin.settings.exam-pins.destroy', $exam->id) }}"
                                  onsubmit="return confirm('Delete this exam PIN type?')" class="inline">
                                @csrf @method('DELETE')
                                <button type="submit"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-red-700 bg-red-50 rounded-lg hover:bg-red-100 transition-colors">
                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    Delete
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="10" class="px-6 py-10 text-center text-slate-400 text-sm">No exam PIN types found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- ── Add Modal ────────────────────────────────────────────────────────── --}}
<div id="addModal" class="fixed inset-0 z-50 hidden flex items-center justify-center bg-black/40 backdrop-blur-sm">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg mx-4 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h4 class="text-base font-bold text-slate-800">Add Exam PIN Type</h4>
            <button onclick="closeModal('addModal')" class="text-slate-400 hover:text-slate-600">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <form method="POST" action="{{ route('admin.settings.exam-pins.store') }}" class="px-6 py-5 space-y-4">
            @csrf
            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-slate-500 mb-1">Exam Name <span class="text-red-500">*</span></label>
                    <input type="text" name="name" required placeholder="e.g. WAEC Result Checker PIN"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Slug <span class="text-red-500">*</span></label>
                    <input type="text" name="slug" required placeholder="e.g. waec"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Amount (₦) <span class="text-red-500">*</span></label>
                    <input type="number" name="amount" required step="0.01" min="0" placeholder="e.g. 3600"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">VTPass Service ID</label>
                    <input type="text" name="vtpass_service_id" placeholder="e.g. waec"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">EasyAccess Endpoint</label>
                    <input type="text" name="easyaccess_endpoint" placeholder="e.g. /api/waec_v2.php"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">PrimeBiller Provider ID</label>
                    <input type="number" name="primebiller_provider_id" min="0" placeholder="e.g. 1"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Payscribe Service ID</label>
                    <input type="text" name="payscribe_service_id" placeholder="e.g. waec"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                </div>
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-slate-500 mb-1">Usage Instructions</label>
                    <textarea name="instructions" rows="2" placeholder="Optional instructions displayed on receipt / PDF"
                              class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30"></textarea>
                </div>
                <div class="col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" value="1" id="add_is_active" checked class="rounded border-slate-300 text-green-500">
                    <label for="add_is_active" class="text-sm text-slate-600">Active</label>
                </div>
            </div>
            <div class="pt-2 flex justify-end gap-3">
                <button type="button" onclick="closeModal('addModal')"
                        class="px-4 py-2 text-sm font-medium text-slate-600 bg-slate-100 rounded-xl hover:bg-slate-200 transition-colors">Cancel</button>
                <button type="submit"
                        class="px-4 py-2 text-sm font-semibold text-white rounded-xl transition-opacity hover:opacity-90"
                        style="background:{{ $themeColor }}">Add Exam PIN</button>
            </div>
        </form>
    </div>
</div>

{{-- ── Edit Modal ───────────────────────────────────────────────────────── --}}
<div id="editModal" class="fixed inset-0 z-50 hidden flex items-center justify-center bg-black/40 backdrop-blur-sm">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg mx-4 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h4 class="text-base font-bold text-slate-800">Edit Exam PIN Type</h4>
            <button onclick="closeModal('editModal')" class="text-slate-400 hover:text-slate-600">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <form id="editForm" method="POST" action="" class="px-6 py-5 space-y-4">
            @csrf @method('PATCH')
            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-slate-500 mb-1">Exam Name <span class="text-red-500">*</span></label>
                    <input type="text" id="edit_name" name="name" required
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Slug <span class="text-red-500">*</span></label>
                    <input type="text" id="edit_slug" name="slug" required
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Amount (₦) <span class="text-red-500">*</span></label>
                    <input type="number" id="edit_amount" name="amount" required step="0.01" min="0"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">VTPass Service ID</label>
                    <input type="text" id="edit_vtpass_service_id" name="vtpass_service_id"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">EasyAccess Endpoint</label>
                    <input type="text" id="edit_easyaccess_endpoint" name="easyaccess_endpoint"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">PrimeBiller Provider ID</label>
                    <input type="number" id="edit_primebiller_provider_id" name="primebiller_provider_id" min="0"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Payscribe Service ID</label>
                    <input type="text" id="edit_payscribe_service_id" name="payscribe_service_id"
                           class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30 font-mono text-xs">
                </div>
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-slate-500 mb-1">Usage Instructions</label>
                    <textarea id="edit_instructions" name="instructions" rows="2"
                              class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-vtu-primary/30"></textarea>
                </div>
                <div class="col-span-2 flex items-center gap-2">
                    <input type="checkbox" id="edit_is_active" name="is_active" value="1" class="rounded border-slate-300 text-green-500">
                    <label for="edit_is_active" class="text-sm text-slate-600">Active</label>
                </div>
            </div>
            <div class="pt-2 flex justify-end gap-3">
                <button type="button" onclick="closeModal('editModal')"
                        class="px-4 py-2 text-sm font-medium text-slate-600 bg-slate-100 rounded-xl hover:bg-slate-200 transition-colors">Cancel</button>
                <button type="submit"
                        class="px-4 py-2 text-sm font-semibold text-white rounded-xl transition-opacity hover:opacity-90"
                        style="background:{{ $themeColor }}">Save Changes</button>
            </div>
        </form>
    </div>
</div>

@endsection

@section('scripts')
<script>
    const baseUrl = '{{ url("admin/settings/exam-pins") }}';

    function openAddModal() { document.getElementById('addModal').classList.remove('hidden'); }
    function closeModal(id) { document.getElementById(id).classList.add('hidden'); }

    function openEditModal(exam) {
        document.getElementById('edit_name').value                    = exam.name ?? '';
        document.getElementById('edit_slug').value                    = exam.slug ?? '';
        document.getElementById('edit_amount').value                  = exam.amount ?? '';
        document.getElementById('edit_vtpass_service_id').value       = exam.vtpass_service_id ?? '';
        document.getElementById('edit_easyaccess_endpoint').value     = exam.easyaccess_endpoint ?? '';
        document.getElementById('edit_primebiller_provider_id').value = exam.primebiller_provider_id ?? '';
        document.getElementById('edit_payscribe_service_id').value    = exam.payscribe_service_id ?? '';
        document.getElementById('edit_instructions').value            = exam.instructions ?? '';
        document.getElementById('edit_is_active').checked             = Boolean(exam.is_active);
        document.getElementById('editForm').action                    = baseUrl + '/' + exam.id;
        document.getElementById('editModal').classList.remove('hidden');
    }
</script>
@endsection
