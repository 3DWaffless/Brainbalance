{{-- FILE: resources/views/modules/read.blade.php --}}
@extends('layouts.app')

@section('title', $module->title . ' - Study Reader')

@section('content')
@php
    $ext = strtolower((string) ($module->file_type ?: pathinfo((string) $module->file_name, PATHINFO_EXTENSION)));
    $mediaCategory = match (true) {
        in_array($ext, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv'], true) => 'video',
        in_array($ext, ['mp3', 'wav', 'm4a', 'flac', 'aac', 'wma', 'opus'], true) => 'audio',
        in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'], true) => 'image',
        in_array($ext, ['txt', 'md', 'csv', 'json', 'log'], true) => 'text',
        $ext === 'pdf' => 'pdf',
        default => 'document',
    };

    $paneBadge = match ($mediaCategory) {
        'video'    => '🎬 Video Player',
        'audio'    => '🎧 Audio Player',
        'image'    => '🖼️ Picture Viewer',
        'text'     => '📝 Text Reader',
        'pdf'      => '📕 PDF Reader',
        default    => '📘 Document Viewer',
    };

    $aiIntroVerb = match ($mediaCategory) {
        'video' => 'watched and listened to',
        'audio' => 'listened to',
        'image' => 'looked at',
        default => 'read',
    };

    $siblings = isset($siblingModules) ? $siblingModules : collect();
    $currentIndex = $siblings->search(fn ($item) => (int) $item->id === (int) $module->id);
    $prevModule = ($currentIndex !== false && $currentIndex > 0) ? $siblings[$currentIndex - 1] : null;
    $nextModule = ($currentIndex !== false && $currentIndex < ($siblings->count() - 1)) ? $siblings[$currentIndex + 1] : null;
@endphp

<style>
    .reader-grid {
        display: grid;
        grid-template-columns: minmax(340px, 1fr) minmax(360px, 1fr);
        gap: 18px;
        height: calc(100vh - 205px);
        min-height: 520px;
    }
    .reader-pane {
        background: #fff;
        border: 3px solid var(--bb-border, #C7E0FF);
        border-radius: 24px;
        box-shadow: 0 6px 0 var(--bb-border, #C7E0FF);
        overflow: hidden;
        display: flex;
        flex-direction: column;
        min-height: 0;
    }
    .pane-header {
        padding: 12px 18px;
        font-size: 13px;
        font-weight: 900;
        color: var(--bb-text, #0F2D52);
        background: var(--bb-blue-soft, #EBF5FF);
        border-bottom: 3px dashed var(--bb-border, #C7E0FF);
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }
    .reader-pane.ai .pane-header {
        color: var(--bb-blue, #1D7BF2);
        background: linear-gradient(90deg, #EBF5FF 0%, #ECFCCB 100%);
    }
    .doc-frame {
        flex: 1;
        width: 100%;
        border: 0;
        min-height: 0;
        background: #f8fafc;
    }
    #ai-chat-box {
        flex: 1;
        overflow-y: auto;
        padding: 16px;
        background: var(--bb-bg, #F3F9FF);
        display: flex;
        flex-direction: column;
        gap: 12px;
        min-height: 0;
    }
    .msg {
        padding: 12px 15px;
        border-radius: 18px;
        font-size: 13.5px;
        font-weight: 700;
        line-height: 1.55;
        max-width: 90%;
        white-space: pre-wrap;
        word-wrap: break-word;
    }
    .msg.bot  {
        background: #FFFFFF;
        border: 2.5px solid var(--bb-border, #C7E0FF);
        color: var(--bb-text, #0F2D52);
        align-self: flex-start;
        box-shadow: 0 3px 0 #E2EEFF;
    }
    .msg.user {
        background: var(--bb-blue, #1D7BF2);
        color: #fff;
        align-self: flex-end;
        border: 2px solid var(--bb-blue-dark, #155EC2);
        box-shadow: 0 3px 0 #155EC2;
    }
    .msg.warn {
        background: #FEF3C7;
        border: 2px solid #FCD34D;
        color: #92400E;
        align-self: flex-start;
    }
    .suggestions {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        padding: 10px 14px 4px;
        background: #fff;
        flex-shrink: 0;
    }
    .suggestions button {
        border: 2px solid var(--bb-border, #C7E0FF);
        background: var(--bb-bg, #F3F9FF);
        color: var(--bb-blue, #1D7BF2);
        font-size: 11px;
        font-weight: 900;
        padding: 6px 12px;
        border-radius: 50px;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .suggestions button:hover {
        background: #DBEAFE;
        border-color: #93C5FD;
    }
    .chat-form {
        display: flex;
        gap: 8px;
        padding: 12px 14px;
        background: #fff;
        border-top: 3px dashed var(--bb-border, #C7E0FF);
        flex-shrink: 0;
    }
    .chat-input {
        flex: 1;
        padding: 11px 14px;
        border-radius: 14px;
        border: 2.5px solid var(--bb-border, #C7E0FF);
        background: var(--bb-bg, #F3F9FF);
        font-size: 13px;
        font-weight: 800;
        color: var(--bb-text, #0F2D52);
        outline: none;
    }
    .chat-input:focus {
        border-color: var(--bb-blue, #1D7BF2);
        background: #fff;
    }
    @media (max-width: 900px) {
        .reader-grid { grid-template-columns: 1fr; grid-template-rows: 52vh 65vh; height: auto; }
    }
</style>

<!-- Header Bar -->
<div class="card-tactile mb-4 space-y-3">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-2 mb-2">
                <a href="{{ route('subjects.show', ['classroom' => $module->class_id, 'tab' => 'modules']) }}" class="btn-tactile-ghost text-xs py-1.5 px-3">
                    &larr; Back to Modules
                </a>
                @if(isset($section) && $section)
                    <span class="px-3 py-1 rounded-full bg-sky-100 border border-sky-300 text-[#0066D6] font-black text-[11px]">
                        📚 Module {{ $section->position }}: {{ $section->title }}
                    </span>
                @endif
            </div>
            <h1 class="font-display text-xl sm:text-2xl font-bold text-brand-text">📖 {{ $module->title }}</h1>
            @if(!empty($module->description))
                <p class="text-xs font-bold text-slate-500 mt-1">{{ $module->description }}</p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(Auth::check() && (Auth::user()->isTeacher() || Auth::user()->role === 'admin'))
                <a href="{{ route('quiz.create', ['module_id' => $module->id]) }}" class="btn-tactile-teal text-xs py-2.5 px-4">
                    ⚡ Generate Quiz
                </a>
            @endif
            <a href="{{ route('modules.download', $module->id) }}" class="btn-tactile-primary text-xs py-2.5 px-4">
                ⬇️ Download {{ strtoupper($ext ?: 'File') }}
            </a>
        </div>
    </div>

    <!-- Canvas Module Sibling Switcher -->
    @if($siblings->count() > 1)
        <div class="pt-2.5 border-t-2 border-dashed border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="text-[11px] font-black uppercase text-slate-400 mr-1">Module Items:</span>
                @foreach($siblings as $item)
                    @php
                        $isCurrent = (int) $item->id === (int) $module->id;
                    @endphp
                    <a href="{{ route('modules.read', $item->id) }}"
                       class="px-3 py-1 rounded-full text-xs font-black transition {{ $isCurrent ? 'bg-[#0066D6] text-white' : 'bg-[#F2FAFF] text-[#3E5A7A] hover:bg-[#E0F2FE] border border-[#B8E2F8]' }}">
                        {{ $loop->iteration }}. {{ $item->title }}
                    </a>
                @endforeach
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                @if($prevModule)
                    <a href="{{ route('modules.read', $prevModule->id) }}" class="px-2.5 py-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-black text-slate-700">
                        &larr; Prev
                    </a>
                @endif
                @if($nextModule)
                    <a href="{{ route('modules.read', $nextModule->id) }}" class="px-2.5 py-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-black text-slate-700">
                        Next &rarr;
                    </a>
                @endif
            </div>
        </div>
    @endif
</div>

<div class="reader-grid">
    <!-- LEFT: Adaptive Multi-Format Content Viewer -->
    <div class="reader-pane">
        <div class="pane-header">
            <span class="truncate">{{ $paneBadge }} — {{ $module->file_name }}</span>
            <span class="px-2 py-0.5 rounded-full bg-white border border-sky-200 text-[10px] font-black text-[#0066D6] uppercase shrink-0">
                {{ $ext ?: 'FILE' }}
            </span>
        </div>

        @if($mediaCategory === 'video')
            <div class="flex-1 bg-slate-950 flex items-center justify-center p-2 min-h-0">
                <video controls playsinline preload="metadata" class="w-full h-full max-h-full rounded-xl">
                    <source src="{{ route('modules.view', $module->id) }}">
                    Your browser does not support video playback.
                </video>
            </div>
        @elseif($mediaCategory === 'audio')
            <div class="flex-1 bg-gradient-to-b from-[#F2FAFF] to-white flex flex-col items-center justify-center p-6 text-center gap-4">
                <div class="w-20 h-20 rounded-3xl bg-sky-100 border-3 border-[#B8E2F8] flex items-center justify-center text-4xl shadow-xs">
                    🎧
                </div>
                <div>
                    <h2 class="font-display text-lg font-bold text-brand-text">{{ $module->title }}</h2>
                    <p class="text-xs font-bold text-slate-500 mt-0.5">{{ $module->file_name }} • {{ $module->formatted_size }}</p>
                </div>
                <audio controls preload="metadata" class="w-full max-w-md">
                    <source src="{{ route('modules.view', $module->id) }}">
                    Your browser does not support audio playback.
                </audio>
                <p class="text-[11px] font-extrabold text-[#0066D6] max-w-sm">
                    💡 BrainBalance AI has listened to this audio lesson—ask any question on the right!
                </p>
            </div>
        @elseif($mediaCategory === 'image')
            <div class="flex-1 bg-slate-100 overflow-auto flex items-center justify-center p-4 min-h-0">
                <img src="{{ route('modules.view', $module->id) }}"
                     alt="{{ $module->title }}"
                     class="max-w-full max-h-full object-contain rounded-xl shadow-sm bg-white">
            </div>
        @elseif(in_array($mediaCategory, ['pdf', 'text'], true))
            <iframe class="doc-frame" src="{{ route('modules.view', $module->id) }}#toolbar=1&navpanes=0" title="{{ $module->title }}"></iframe>
        @else
            <div class="flex-1 bg-gradient-to-b from-[#F2FAFF] to-white flex flex-col items-center justify-center p-6 text-center gap-4">
                <div class="w-20 h-20 rounded-3xl bg-sky-100 border-3 border-[#B8E2F8] flex items-center justify-center text-4xl">
                    📘
                </div>
                <div>
                    <h2 class="font-display text-lg font-bold text-brand-text">{{ $module->title }}</h2>
                    <p class="text-xs font-bold text-slate-500 mt-0.5">{{ $module->file_name }} • {{ $module->formatted_size }}</p>
                </div>
                <p class="text-xs font-extrabold text-slate-600 max-w-sm">
                    BrainBalance AI has read the contents of this document. You can ask questions on the right or download the file to open it on your device.
                </p>
                <a href="{{ route('modules.download', $module->id) }}" class="btn-tactile-primary text-xs py-2.5 px-5">
                    ⬇️ Download {{ strtoupper($ext ?: 'Document') }}
                </a>
            </div>
        @endif
    </div>

    <!-- RIGHT: AI Assistant -->
    <div class="reader-pane ai">
        <div class="pane-header">
            <span>🤖 BrainBalance AI Study Buddy</span>
            <span class="px-2.5 py-0.5 rounded-full bg-white border border-sky-200 text-[10px] font-black text-brand-coral">Multi-Modal AI</span>
        </div>
        <div id="ai-chat-box">
            <div class="msg bot">
                👋 Hi! I'm your BrainBalance Study Buddy. I've {{ $aiIntroVerb }} <strong>{{ $module->title }}</strong>. Ask me anything about this lesson!
            </div>
        </div>
        <div class="suggestions" id="ai-suggestions">
            <button type="button" onclick="useSuggestion(this)">✨ Summarize this</button>
            <button type="button" onclick="useSuggestion(this)">🔤 What are the key words?</button>
            <button type="button" onclick="useSuggestion(this)">🎯 Quiz me with 3 questions</button>
            <button type="button" onclick="useSuggestion(this)">🧒 Explain it simply</button>
        </div>
        <form class="chat-form" onsubmit="sendAiMessage(event)">
            <input type="text" id="ai-user-input" class="chat-input" placeholder="Ask a question about this content..." autocomplete="off" required>
            <button type="submit" id="ai-send-btn" class="btn-tactile-primary px-4 py-2 text-xs shrink-0">Send 🚀</button>
        </form>
    </div>
</div>

<script>
    const AI_URL   = @json(route('modules.ai-chat', $module->id));
    const chatBox  = document.getElementById('ai-chat-box');
    const input    = document.getElementById('ai-user-input');
    const sendBtn  = document.getElementById('ai-send-btn');
    const history  = [];

    function speakText(text) {
        if (!('speechSynthesis' in window)) return;
        window.speechSynthesis.cancel();
        const utterance = new SpeechSynthesisUtterance(text.replace(/\*\*/g, ''));
        utterance.rate = 0.94;
        utterance.pitch = 1.05;
        window.speechSynthesis.speak(utterance);
    }

    function addMessage(text, type) {
        const el = document.createElement('div');
        el.className = 'msg ' + type;
        if (type === 'bot') {
            const body = document.createElement('div');
            body.innerHTML = escapeHtml(text).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
            el.appendChild(body);

            if (text !== 'Thinking...') {
                const listenBtn = document.createElement('button');
                listenBtn.type = 'button';
                listenBtn.textContent = '🔊 Listen';
                listenBtn.style.cssText = 'margin-top:8px; display:inline-flex; align-items:center; gap:4px; padding:3px 10px; border-radius:999px; background:#EBF5FF; border:1.5px solid #BAE6FD; color:#0284C7; font-size:11px; font-weight:900; cursor:pointer;';
                listenBtn.onclick = () => speakText(text);
                el.appendChild(listenBtn);
            }
        } else {
            el.textContent = text;
        }
        chatBox.appendChild(el);
        chatBox.scrollTop = chatBox.scrollHeight;
        return el;
    }

    function escapeHtml(str) {
        const d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML;
    }

    function useSuggestion(btn) {
        input.value = btn.textContent.replace(/^[^\w]+/, '').trim();
        document.getElementById('ai-suggestions').style.display = 'none';
        input.form.requestSubmit();
    }

    async function sendAiMessage(e) {
        e.preventDefault();
        const message = input.value.trim();
        if (!message) return;

        addMessage(message, 'user');
        input.value = '';
        sendBtn.disabled = true;
        input.disabled = true;

        const typing = addMessage('Thinking...', 'bot');

        try {
            const res = await fetch(AI_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ message: message, history: history.slice(-6) })
            });
            const data = await res.json();
            typing.remove();

            if (data.reply) {
                addMessage(data.reply, 'bot');
                history.push({ role: 'user', content: message });
                history.push({ role: 'assistant', content: data.reply });
            } else {
                addMessage(data.error || 'Something went wrong. Please try again.', 'warn');
            }
        } catch (err) {
            typing.remove();
            addMessage('⚠️ Unable to connect to the AI assistant. Please try again.', 'warn');
        } finally {
            sendBtn.disabled = false;
            input.disabled = false;
            input.focus();
        }
    }
</script>
@endsection