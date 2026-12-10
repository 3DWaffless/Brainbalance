{{-- FILE: resources/views/modules/index.blade.php --}}
@extends('layouts.app')

@section('title', 'Learning Modules - ' . config('app.name', 'BrainBalance'))

@section('content')
<style>
    .module-grid { display: grid; grid-template-columns: {{ Auth::user()->isTeacher() ? '1fr 1.5fr' : '1fr' }}; gap: 20px; }
    .module-item { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 16px; background: var(--color-brand-bg, #F3F9FF); border-radius: 16px; border: 2px solid var(--color-brand-border, #C7E0FF); margin-bottom: 10px; }
    .module-title { font-size: 14px; font-weight: 900; color: var(--color-brand-text, #0F2D52); }
    .module-sub { font-size: 11px; font-weight: 700; color: #888; margin-top: 2px; }

    /* MINI VIEWER MODAL + SIDE-BY-SIDE AI ASSISTANT */
    .viewer-modal { display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.65); backdrop-filter: blur(4px); z-index: 100; align-items: center; justify-content: center; padding: 16px; }
    .viewer-modal.open { display: flex; }
    .viewer-body { background: #fff; border-radius: 24px; width: 95%; max-width: 1320px; height: 86vh; display: flex; flex-direction: column; overflow: hidden; border: 4px solid var(--color-brand-border, #C7E0FF); box-shadow: 0 20px 40px rgba(0,0,0,0.2); }
    .viewer-header { display: flex; justify-content: space-between; align-items: center; padding: 12px 20px; background: var(--color-brand-bg, #F3F9FF); border-bottom: 3px solid var(--color-brand-border, #C7E0FF); flex-shrink: 0; }
    .viewer-content { flex: 1; display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(340px, 0.9fr); min-height: 0; background: #fff; }

    /* Left: Mini Viewer */
    .mini-pdf-pane { display: flex; flex-direction: column; background: #f8fafc; border-right: 3px solid var(--color-brand-border, #C7E0FF); min-height: 0; }
    .mini-pdf-bar { padding: 8px 14px; background: #f8fafc; border-bottom: 2px solid var(--color-brand-border, #C7E0FF); font-size: 11px; font-weight: 900; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em; flex-shrink: 0; }
    #viewerMediaHost { flex: 1; display: flex; min-height: 0; overflow: hidden; }
    .viewer-frame { flex: 1; border: none; width: 100%; height: 100%; min-height: 0; background: #fff; }

    /* Right: AI Assistant */
    .ai-drawer { display: flex; flex-direction: column; background: #fff; min-height: 0; }
    .ai-header { padding: 10px 16px; background: var(--color-brand-coral, #2488F4); color: #fff; font-weight: 900; font-size: 13px; display: flex; align-items: center; justify-content: space-between; flex-shrink: 0; }
    .ai-messages { flex: 1; padding: 14px; overflow-y: auto; display: flex; flex-direction: column; gap: 10px; font-size: 13px; background: var(--color-brand-bg, #F4F9FF); min-height: 0; }
    .msg { padding: 10px 14px; border-radius: 14px; max-width: 88%; line-height: 1.45; font-weight: 700; word-break: break-word; }
    .msg.user { background: var(--color-brand-coral, #2488F4); color: #fff; align-self: flex-end; border-bottom-right-radius: 3px; }
    .msg.ai { background: #fff; color: var(--color-brand-text, #1E293B); border: 2px solid var(--color-brand-border, #DCEBFF); align-self: flex-start; border-bottom-left-radius: 3px; }
    .msg.ai p { margin-bottom: 6px; }
    .msg.ai p:last-child { margin-bottom: 0; }
    .msg.ai ul, .msg.ai ol { margin-left: 16px; margin-bottom: 6px; }
    .ai-input-wrap { padding: 12px; border-top: 2px solid var(--color-brand-border, #DCEBFF); display: flex; gap: 8px; background: #fff; flex-shrink: 0; }
    .ai-input { flex: 1; height: 40px; border-radius: 12px; border: 2px solid var(--color-brand-border, #DCEBFF); background: var(--color-brand-bg, #F4F9FF); padding: 0 12px; font-size: 13px; font-weight: 700; outline: none; }
    .ai-input:focus { border-color: var(--color-brand-coral, #2488F4); background: #fff; }
    .ai-send { height: 40px; padding: 0 16px; background: var(--color-brand-coral, #2488F4); color: #fff; border: none; border-radius: 12px; font-weight: 900; font-size: 13px; cursor: pointer; }

    @media (max-width: 900px) {
        .module-grid { grid-template-columns: 1fr; }
        .viewer-content { grid-template-columns: 1fr; grid-template-rows: 45% 55%; }
        .mini-pdf-pane { border-right: none; border-bottom: 3px solid var(--color-brand-border, #C7E0FF); }
    }
</style>

<div class="mb-6">
    <h1 class="text-2xl sm:text-3xl font-black text-brand-text">Learning Modules 📚</h1>
    <p class="text-sm font-bold text-gray-500 mt-1">
        @if(Auth::user()->isTeacher())
            Upload and manage course resources for your students.
        @else
            View lessons with your side-by-side AI Study Assistant!
        @endif
    </p>
</div>

<div class="module-grid">
    @if(Auth::user()->isTeacher())
    <div class="flex flex-col gap-5">
        {{-- UPLOAD MODULE CARD --}}
        <div class="bg-white border-4 border-brand-border rounded-3xl p-5 shadow-sm">
            <h2 class="text-lg font-black text-brand-text mb-3">Upload Module ⬆️</h2>
            <form action="{{ route('modules.store') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-3">
                @csrf
                <div>
                    <label class="block text-xs font-black text-gray-500 uppercase mb-1">Title *</label>
                    <input type="text" name="title" value="{{ old('title') }}" required class="w-full px-3.5 py-2 rounded-xl border-2 border-brand-border bg-brand-bg font-bold text-sm">
                </div>
                <div>
                    <label class="block text-xs font-black text-gray-500 uppercase mb-1">Topic (Optional)</label>
                    <select name="topic_id" class="w-full px-3.5 py-2 rounded-xl border-2 border-brand-border bg-brand-bg font-bold text-sm">
                        <option value="">-- Select Topic --</option>
                        @foreach($topics as $topic)
                            <option value="{{ $topic->id }}">{{ $topic->name ?? $topic->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-black text-gray-500 uppercase mb-1">Description</label>
                    <textarea name="description" rows="2" class="w-full px-3.5 py-2 rounded-xl border-2 border-brand-border bg-brand-bg font-bold text-sm">{{ old('description') }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-black text-gray-500 uppercase mb-1">Document File *</label>
                    <input type="file" name="file" accept=".pdf,.txt,.md,.csv,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.mp4,.webm,.mov,.mp3,.wav,.m4a,.jpg,.jpeg,.png,.webp" required class="text-xs font-bold">
                </div>
                <button type="submit" class="btn-tactile-primary justify-center mt-1">
                    Upload Resource
                </button>
            </form>
        </div>

        {{-- GENERATE AI QUIZ CARD --}}
        <div class="bg-white border-4 border-brand-border rounded-3xl p-5 shadow-sm">
            <h2 class="text-lg font-black text-brand-text mb-3">Generate AI Quiz ⚡</h2>
            <form action="{{ route('quiz.generateFromPdf') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-3">
                @csrf
                <div>
                    <label class="block text-xs font-black text-gray-500 uppercase mb-1">Assign to Class *</label>
                    <select name="class_id" required class="w-full px-3.5 py-2 rounded-xl border-2 border-brand-border bg-brand-bg font-bold text-sm">
                        <option value="">-- Select Class --</option>
                        @foreach(Auth::user()->ownedClasses as $class)
                            <option value="{{ $class->id }}">{{ $class->class_name ?? $class->name }} ({{ $class->subject }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-black text-gray-500 uppercase mb-1">Subject *</label>
                    <select name="subject" required class="w-full px-3.5 py-2 rounded-xl border-2 border-brand-border bg-brand-bg font-bold text-sm">
                        <option value="math">Mathematics</option>
                        <option value="english">English</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-black text-gray-500 uppercase mb-1">Lesson PDF *</label>
                    <input type="file" name="pdf_file" accept=".pdf" required class="text-xs font-bold">
                </div>
                <button type="submit" class="btn-tactile-primary justify-center mt-1">
                    Generate Quiz
                </button>
            </form>
        </div>
    </div>
    @endif

    {{-- AVAILABLE MODULES --}}
    <div class="bg-white border-4 border-brand-border rounded-3xl p-5 shadow-sm">
        <h2 class="text-lg font-black text-brand-text mb-4">Available Resources 📂</h2>
        @if(count($modules) === 0)
            <p class="text-sm text-gray-400 font-bold">No learning modules uploaded yet.</p>
        @else
            @foreach($modules as $module)
                @php
                    $modExt = strtolower((string) ($module->file_type ?: pathinfo((string) $module->file_name, PATHINFO_EXTENSION)));
                @endphp
                <div class="module-item">
                    <div class="min-w-0">
                        <div class="module-title truncate">{{ $module->title }}</div>
                        <div class="module-sub">
                            {{ strtoupper($modExt ?: 'FILE') }} &bull; {{ $module->formatted_size }} &bull; {{ optional($module->created_at)->format('M d, Y') }}
                        </div>
                        @if($module->description)
                            <p class="text-xs text-gray-600 font-bold mt-1">{{ $module->description }}</p>
                        @endif
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button type="button"
                            data-view-url="{{ route('modules.view', $module->id) }}"
                            data-download-url="{{ route('modules.download', $module->id) }}"
                            data-title="{{ $module->title }}"
                            data-ext="{{ $modExt }}"
                            data-module-id="{{ $module->id }}"
                            onclick="openViewer(this)"
                            class="btn-tactile-primary text-xs py-2 px-3.5 cursor-pointer">
                            👁️ View
                        </button>
                        <a href="{{ route('modules.read', $module->id) }}"
                           class="px-3.5 py-2 rounded-2xl border-2 border-lime-400 bg-lime-500 text-white font-black text-xs hover:bg-lime-600 transition-all">
                            🤖 Full Reader
                        </a>
                        <a href="{{ route('modules.download', $module->id) }}"
                           class="px-3.5 py-2 rounded-2xl border-2 border-brand-border bg-white text-brand-text font-black text-xs hover:bg-brand-bg transition-all">
                            ⬇️
                        </a>
                    </div>
                </div>
            @endforeach
        @endif
    </div>
</div>

{{-- MINI VIEWER + AI ASSISTANT MODAL --}}
<div class="viewer-modal" id="viewerModal">
    <div class="viewer-body">
        <div class="viewer-header">
            <div class="font-black text-base text-brand-text truncate" id="viewerTitle">Document Viewer</div>
            <button type="button" onclick="closeViewer()" class="w-8 h-8 rounded-xl border-2 border-brand-border bg-white font-black text-gray-500 hover:text-brand-coral cursor-pointer">✕</button>
        </div>
        <div class="viewer-content">
            <!-- LEFT: Mini Viewer -->
            <div class="mini-pdf-pane">
                <div class="mini-pdf-bar" id="viewerPaneBar">📄 Mini Document Viewer</div>
                <div id="viewerMediaHost"></div>
            </div>

            <!-- RIGHT: AI Assistant -->
            <div class="ai-drawer">
                <div class="ai-header">
                    <span>🤖 AI Study Assistant</span>
                    <span class="text-[11px] opacity-85">Ask about this lesson</span>
                </div>
                <div class="ai-messages" id="aiMessages">
                    <div class="msg ai">👋 Hi! Read the lesson on the left and ask me anything about it!</div>
                </div>
                <div class="ai-input-wrap">
                    <input type="text" id="aiInput" class="ai-input" placeholder="Ask a question..." onkeydown="if(event.key === 'Enter') sendAiMessage()">
                    <button type="button" id="aiSendBtn" class="ai-send" onclick="sendAiMessage()">Send</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
<script>
    let currentModuleId = null;
    let viewerChatHistory = [];

    function escHtml(str) {
        return String(str).replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m]);
    }

    function openViewer(btn) {
        const viewUrl     = btn.getAttribute('data-view-url') || '';
        const downloadUrl = btn.getAttribute('data-download-url') || viewUrl;
        const title       = btn.getAttribute('data-title') || 'Document Viewer';
        const ext         = (btn.getAttribute('data-ext') || '').toLowerCase();
        currentModuleId   = btn.getAttribute('data-module-id');
        viewerChatHistory = [];

        document.getElementById('viewerTitle').innerText = title;

        const bar  = document.getElementById('viewerPaneBar');
        const host = document.getElementById('viewerMediaHost');

        if (['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv'].includes(ext)) {
            bar.innerText = '🎬 Video Player';
            host.innerHTML = `<div style="flex:1;background:#020617;display:flex;align-items:center;justify-content:center;padding:8px;"><video controls playsinline preload="metadata" style="width:100%;height:100%;max-height:100%;border-radius:12px;"><source src="${escHtml(viewUrl)}"></video></div>`;
        } else if (['mp3', 'wav', 'm4a', 'flac', 'aac', 'wma', 'opus'].includes(ext)) {
            bar.innerText = '🎧 Audio Player';
            host.innerHTML = `<div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;text-align:center;gap:12px;"><div style="font-size:42px;">🎧</div><div style="font-weight:900;">${escHtml(title)}</div><audio controls preload="metadata" style="width:100%;max-width:420px;"><source src="${escHtml(viewUrl)}"></audio></div>`;
        } else if (['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'].includes(ext)) {
            bar.innerText = '🖼️ Image Viewer';
            host.innerHTML = `<div style="flex:1;overflow:auto;display:flex;align-items:center;justify-content:center;padding:16px;background:#f1f5f9;"><img src="${escHtml(viewUrl)}" alt="${escHtml(title)}" style="max-width:100%;max-height:100%;object-fit:contain;border-radius:12px;background:#fff;"></div>`;
        } else if (['pdf', 'txt', 'md', 'csv', 'json', 'log'].includes(ext)) {
            bar.innerText = ext === 'pdf' ? '📕 Mini PDF Viewer' : '📝 Text Reader';
            host.innerHTML = `<iframe class="viewer-frame" src="${escHtml(viewUrl)}#toolbar=1&navpanes=0" title="${escHtml(title)}"></iframe>`;
        } else {
            bar.innerText = `📘 ${ext ? ext.toUpperCase() : 'Document'}`;
            host.innerHTML = `<div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;text-align:center;gap:12px;"><div style="font-size:44px;">📘</div><div style="font-weight:900;">${escHtml(title)}</div><p style="font-size:12px;font-weight:700;color:#475569;max-width:340px;">Download this file to open it on your device, or ask the AI Study Assistant on the right!</p><a href="${escHtml(downloadUrl)}" class="btn-tactile-primary text-xs py-2 px-4">⬇️ Download ${escHtml(ext ? ext.toUpperCase() : 'File')}</a></div>`;
        }

        const chatBox = document.getElementById('aiMessages');
        chatBox.innerHTML = `<div class="msg ai">👋 Hi! Read <strong>${escHtml(title)}</strong> on the left and ask me anything about it!</div>`;
        document.getElementById('viewerModal').classList.add('open');
    }

    function closeViewer() {
        document.getElementById('viewerModal').classList.remove('open');
        document.getElementById('viewerMediaHost').innerHTML = '';
        currentModuleId = null;
        viewerChatHistory = [];
    }

    async function sendAiMessage() {
        const input = document.getElementById('aiInput');
        const sendBtn = document.getElementById('aiSendBtn');
        const text = input.value.trim();
        if (!text || !currentModuleId) return;

        const chatBox = document.getElementById('aiMessages');
        const userMsg = document.createElement('div');
        userMsg.className = 'msg user';
        userMsg.innerText = text;
        chatBox.appendChild(userMsg);
        input.value = '';
        input.disabled = true;
        sendBtn.disabled = true;
        chatBox.scrollTop = chatBox.scrollHeight;

        const aiMsg = document.createElement('div');
        aiMsg.className = 'msg ai';
        aiMsg.innerText = 'Thinking... 🤔';
        chatBox.appendChild(aiMsg);
        chatBox.scrollTop = chatBox.scrollHeight;

        try {
            const response = await fetch(`/modules/${currentModuleId}/ai-chat`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    message: text,
                    prompt: text,
                    history: viewerChatHistory.slice(-6)
                })
            });
            const data = await response.json();
            const replyText = data.reply || data.error || 'Sorry, no response was returned.';
            aiMsg.innerHTML = typeof marked !== 'undefined' ? marked.parse(replyText) : escHtml(replyText);

            if (data.reply) {
                viewerChatHistory.push({ role: 'user', content: text });
                viewerChatHistory.push({ role: 'assistant', content: data.reply });
            }
        } catch (err) {
            aiMsg.innerText = 'Sorry, failed to get a response from the AI assistant.';
        } finally {
            input.disabled = false;
            sendBtn.disabled = false;
            input.focus();
        }
        chatBox.scrollTop = chatBox.scrollHeight;
    }
</script>
@endsection