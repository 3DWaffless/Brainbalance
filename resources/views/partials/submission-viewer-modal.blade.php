{{-- FILE: resources/views/partials/submission-viewer-modal.blade.php --}}
<div id="submissionViewerModal"
     onclick="if (event.target === this) closeSubmissionViewer();"
     class="hidden fixed inset-0 z-50 bg-[#0D2B4E]/65 backdrop-blur-xs flex items-center justify-center p-3 sm:p-5">
    <div class="w-full max-w-5xl max-h-[94vh] bg-white rounded-[30px] border-4 border-[#B8E2F8] shadow-2xl flex flex-col overflow-hidden">
        <!-- Spectrum Bar -->
        <div class="h-1.5 w-full bg-gradient-to-r from-[#0066D6] via-[#1DC4DF] via-[#68CC18] to-[#FF8400] shrink-0"></div>

        <!-- Modal Header -->
        <div class="px-5 py-4 bg-gradient-to-r from-[#EBF5FF] via-[#F2FAFF] to-white border-b-2 border-[#D4F1FC] flex flex-wrap items-center justify-between gap-3 shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <div id="sv-avatar"
                     class="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#0066D6] to-[#1DC4DF] text-white font-display font-bold text-lg flex items-center justify-center shrink-0 shadow-xs">
                    S
                </div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 id="sv-student-name" class="font-display text-lg sm:text-xl font-bold text-[#0D2B4E] truncate">
                            Student Submission
                        </h3>
                        <span id="sv-attempt-badge"
                              class="px-2.5 py-0.5 rounded-full bg-indigo-100 border border-indigo-200 text-indigo-800 font-black text-[11px]">
                            Attempt #1
                        </span>
                        <span id="sv-timeliness-badge"
                              class="px-2.5 py-0.5 rounded-full bg-lime-100 text-lime-800 font-black text-[11px]">
                            On Time
                        </span>
                    </div>
                    <div class="text-xs font-bold text-slate-500 mt-0.5 truncate">
                        <span id="sv-assignment-title" class="text-[#0066D6] font-extrabold">Assignment</span>
                        <span> • </span>
                        <span id="sv-submitted-at">Submitted recently</span>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <span id="sv-status-badge"
                      class="px-3 py-1 rounded-full bg-[#FFF7ED] border-2 border-[#FB923C] text-[#C2410C] text-xs font-black">
                    ⏳ Needs Grading
                </span>
                <button type="button"
                        onclick="closeSubmissionViewer()"
                        title="Close Viewer (Esc)"
                        class="w-9 h-9 rounded-xl bg-white hover:bg-rose-50 border-2 border-[#B8E2F8] hover:border-rose-300 text-[#0D2B4E] hover:text-rose-600 font-black cursor-pointer transition">
                    ✕
                </button>
            </div>
        </div>

        <!-- Scrollable Body: Left Work Viewer + Right XP Grading Panel -->
        <div class="flex-1 overflow-y-auto p-5 grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- Left 7 Columns: Written Answer & Inline File Mini-Viewer -->
            <div class="lg:col-span-7 space-y-4">
                <!-- Written Answer Card -->
                <div id="sv-answer-section" class="space-y-1.5">
                    <div class="text-[11px] font-black uppercase tracking-wider text-slate-500">
                        ✍️ Student Written Response
                    </div>
                    <div id="sv-answer-text"
                         class="p-4 rounded-2xl bg-[#F2FAFF] border-2 border-[#D4F1FC] text-sm font-bold text-[#0D2B4E] whitespace-pre-line break-words leading-relaxed max-h-48 overflow-y-auto">
                    </div>
                </div>

                <!-- Attached Files Mini-Viewer -->
                <div id="sv-files-section" class="space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span id="sv-files-heading" class="text-[11px] font-black uppercase tracking-wider text-slate-500">
                            📎 Attached File Preview
                        </span>
                        <a id="sv-download-active-btn"
                           href="#"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white hover:bg-[#0066D6] border-2 border-[#0066D6] text-[#0066D6] hover:text-white font-black text-xs transition">
                            ⬇️ Download File
                        </a>
                    </div>

                    <!-- Multi-File Switcher Tabs -->
                    <div id="sv-file-tabs" class="hidden flex flex-wrap gap-1.5"></div>

                    <!-- Preview Stage -->
                    <div id="sv-preview-stage"
                         class="rounded-2xl border-2 border-[#B8E2F8] bg-[#F8FCFF] overflow-hidden min-h-[280px] flex items-center justify-center">
                    </div>
                </div>

                <!-- Empty Work Fallback -->
                <div id="sv-empty-work" class="hidden p-6 rounded-2xl bg-slate-50 border-2 border-dashed border-slate-200 text-center text-xs font-bold text-slate-500">
                    No written text or files were attached to this submission.
                </div>
            </div>

            <!-- Right 5 Columns: Instant XP & Feedback Grading Form -->
            <div class="lg:col-span-5 bg-[#FEFCE8] border-3 border-[#FDE047] rounded-[24px] p-5 space-y-4 sticky top-0">
                <div class="flex items-center justify-between pb-2.5 border-b-2 border-dashed border-[#FACC15]">
                    <div>
                        <span class="text-[10px] font-black uppercase tracking-wider text-[#854D0E]">Teacher Evaluation</span>
                        <h4 class="font-display text-lg font-bold text-[#0D2B4E]">⭐ Grade &amp; Award XP</h4>
                    </div>
                    <span id="sv-max-xp-pill"
                          class="px-3 py-1 rounded-full bg-white border border-[#FACC15] text-[#854D0E] font-black text-xs">
                        Max 100 XP
                    </span>
                </div>

                <!-- Quick XP Percentage Buttons -->
                <div>
                    <div class="text-[10px] font-black uppercase text-[#854D0E] mb-1.5">Quick XP Presets</div>
                    <div class="grid grid-cols-3 gap-2">
                        <button type="button" id="sv-preset-full"
                                class="py-1.5 px-2 rounded-xl bg-white hover:bg-amber-100 border-2 border-[#FACC15] text-[11px] font-black text-[#854D0E] cursor-pointer transition">
                            Full (100 XP)
                        </button>
                        <button type="button" id="sv-preset-75"
                                class="py-1.5 px-2 rounded-xl bg-white hover:bg-amber-100 border-2 border-[#FACC15] text-[11px] font-black text-[#854D0E] cursor-pointer transition">
                            75% (75 XP)
                        </button>
                        <button type="button" id="sv-preset-50"
                                class="py-1.5 px-2 rounded-xl bg-white hover:bg-amber-100 border-2 border-[#FACC15] text-[11px] font-black text-[#854D0E] cursor-pointer transition">
                            50% (50 XP)
                        </button>
                    </div>
                </div>

                <form id="sv-grade-form" method="POST" action="#" class="space-y-3.5">
                    @csrf
                    <div>
                        <label for="sv-score-input" class="block text-[11px] font-black uppercase text-[#854D0E] mb-1">
                            XP Points Awarded *
                        </label>
                        <input type="number"
                               id="sv-score-input"
                               name="score"
                               min="0"
                               max="100"
                               required
                               class="w-full px-4 py-2.5 rounded-2xl border-2 border-[#FACC15] bg-white font-display font-bold text-lg text-[#0D2B4E] focus:outline-none focus:border-[#0066D6]">
                    </div>

                    <div>
                        <label for="sv-feedback-input" class="block text-[11px] font-black uppercase text-[#854D0E] mb-1">
                            Teacher Feedback (Optional)
                        </label>
                        <textarea id="sv-feedback-input"
                                  name="teacher_feedback"
                                  rows="4"
                                  placeholder="Great work! Clear steps and neat presentation..."
                                  class="w-full px-3.5 py-2.5 rounded-2xl border-2 border-[#FACC15] bg-white font-bold text-xs text-[#0D2B4E] focus:outline-none focus:border-[#0066D6] resize-none"></textarea>
                    </div>

                    <div class="pt-1 flex flex-col gap-2">
                        <button type="submit"
                                id="sv-submit-btn"
                                class="w-full py-3 px-5 rounded-2xl bg-gradient-to-r from-[#68CC18] to-[#52B00E] text-white font-display font-bold text-sm border-2 border-[#46910D] shadow-[0_4px_0_#46910D] hover:-translate-y-0.5 transition cursor-pointer">
                            ✅ Grade &amp; Award XP
                        </button>
                        <button type="button"
                                onclick="closeSubmissionViewer()"
                                class="w-full py-2 px-4 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-600 font-black text-xs cursor-pointer">
                            Close Preview
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    let svActivePayload = null;

    function svEscape(str) {
        return String(str ?? '').replace(/[&<>"']/g, m => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        })[m]);
    }

    function openSubmissionViewer(payload, initialFileIndex = 0) {
        const modal = document.getElementById('submissionViewerModal');
        if (!modal || !payload) return;

        svActivePayload = payload;
        const maxXp = Math.max(1, Number(payload.max_xp || 100));
        const isGraded = payload.score !== null && payload.score !== undefined && payload.score !== '';

        // Header info
        const studentName = payload.student_name || 'Student';
        document.getElementById('sv-avatar').textContent = studentName.trim().charAt(0).toUpperCase() || 'S';
        document.getElementById('sv-student-name').textContent = studentName;
        document.getElementById('sv-attempt-badge').textContent = 'Attempt #' + (payload.attempt_number || 1);
        document.getElementById('sv-assignment-title').textContent = payload.assignment_title || 'Assignment';
        document.getElementById('sv-submitted-at').textContent = payload.submitted_at ? ('Submitted ' + payload.submitted_at) : '';

        const timeBadge = document.getElementById('sv-timeliness-badge');
        if (payload.is_late) {
            timeBadge.textContent = 'Late';
            timeBadge.className = 'px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-700 font-black text-[11px]';
        } else {
            timeBadge.textContent = 'On Time';
            timeBadge.className = 'px-2.5 py-0.5 rounded-full bg-lime-100 text-lime-800 font-black text-[11px]';
        }

        const statusBadge = document.getElementById('sv-status-badge');
        if (isGraded) {
            const pct = Math.round((Number(payload.score) / maxXp) * 1000) / 10;
            statusBadge.textContent = `🏆 Graded: ${payload.score} / ${maxXp} XP (${pct}%)`;
            statusBadge.className = 'px-3 py-1 rounded-full bg-[#ECFCCB] border-2 border-[#84CC16] text-[#365314] text-xs font-black';
        } else {
            statusBadge.textContent = '⏳ Needs Grading';
            statusBadge.className = 'px-3 py-1 rounded-full bg-[#FFF7ED] border-2 border-[#FB923C] text-[#C2410C] text-xs font-black';
        }

        // Written answer
        const answerSection = document.getElementById('sv-answer-section');
        const answerBox = document.getElementById('sv-answer-text');
        const answerText = (payload.answer_text || '').trim();
        if (answerText !== '') {
            answerSection.classList.remove('hidden');
            answerBox.textContent = answerText;
        } else {
            answerSection.classList.add('hidden');
            answerBox.textContent = '';
        }

        // Attached files
        const files = Array.isArray(payload.files) ? payload.files : [];
        const filesSection = document.getElementById('sv-files-section');
        const emptyWork = document.getElementById('sv-empty-work');

        if (files.length > 0) {
            filesSection.classList.remove('hidden');
            emptyWork.classList.add('hidden');
            renderSubmissionFileTabs(files, initialFileIndex);
            selectSubmissionPreviewFile(initialFileIndex);
        } else {
            filesSection.classList.add('hidden');
            if (answerText === '') {
                emptyWork.classList.remove('hidden');
            } else {
                emptyWork.classList.add('hidden');
            }
        }

        // Grading form setup
        const gradeForm = document.getElementById('sv-grade-form');
        const scoreInput = document.getElementById('sv-score-input');
        const feedbackInput = document.getElementById('sv-feedback-input');
        const submitBtn = document.getElementById('sv-submit-btn');

        gradeForm.action = payload.grade_url || '#';
        scoreInput.max = maxXp;
        scoreInput.value = isGraded ? payload.score : maxXp;
        feedbackInput.value = payload.teacher_feedback || '';

        document.getElementById('sv-max-xp-pill').textContent = `Max ${maxXp} XP`;
        submitBtn.textContent = isGraded ? '🔄 Update Grade & XP' : '✅ Grade & Award XP';

        const pFull = document.getElementById('sv-preset-full');
        const p75 = document.getElementById('sv-preset-75');
        const p50 = document.getElementById('sv-preset-50');
        const val75 = Math.round(maxXp * 0.75);
        const val50 = Math.round(maxXp * 0.5);

        pFull.textContent = `Full (${maxXp})`;
        pFull.onclick = () => { scoreInput.value = maxXp; };
        p75.textContent = `75% (${val75})`;
        p75.onclick = () => { scoreInput.value = val75; };
        p50.textContent = `50% (${val50})`;
        p50.onclick = () => { scoreInput.value = val50; };

        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function renderSubmissionFileTabs(files, activeIndex) {
        const tabsContainer = document.getElementById('sv-file-tabs');
        const heading = document.getElementById('sv-files-heading');

        heading.textContent = files.length === 1
            ? '📎 Attached File Preview'
            : `📎 Attached Files (${files.length} total)`;

        if (files.length <= 1) {
            tabsContainer.innerHTML = '';
            tabsContainer.classList.add('hidden');
            return;
        }

        tabsContainer.classList.remove('hidden');
        tabsContainer.innerHTML = files.map((file, idx) => {
            const isActive = idx === activeIndex;
            const cls = isActive
                ? 'bg-[#0066D6] text-white border-[#004FA8]'
                : 'bg-white text-[#0D2B4E] border-[#B8E2F8] hover:bg-[#EBF5FF]';
            return `<button type="button"
                            onclick="selectSubmissionPreviewFile(${idx})"
                            class="px-3 py-1.5 rounded-xl border-2 text-xs font-black cursor-pointer transition max-w-[220px] truncate ${cls}">
                        ${idx + 1}. ${svEscape(file.name || 'File')}
                    </button>`;
        }).join('');
    }

    function selectSubmissionPreviewFile(index) {
        if (!svActivePayload || !Array.isArray(svActivePayload.files)) return;
        const files = svActivePayload.files;
        const safeIdx = (index >= 0 && index < files.length) ? index : 0;
        const file = files[safeIdx];
        if (!file) return;

        renderSubmissionFileTabs(files, safeIdx);

        const dlBtn = document.getElementById('sv-download-active-btn');
        if (dlBtn) {
            dlBtn.href = file.download_url || '#';
        }

        const stage = document.getElementById('sv-preview-stage');
        const name = String(file.name || 'Submitted File');
        const cleanName = name.split('?')[0].split('#')[0];
        const ext = cleanName.includes('.') ? cleanName.split('.').pop().toLowerCase() : '';
        const viewUrl = file.view_url || '';
        const downloadUrl = file.download_url || '#';

        const imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
        const videoExts = ['mp4', 'webm', 'ogg', 'mov'];
        const audioExts = ['mp3', 'wav', 'm4a', 'ogg', 'aac', 'flac'];
        const inlineFrameExts = ['pdf', 'txt', 'csv', 'md', 'json', 'html', 'htm', 'xml', 'log'];

        if (imageExts.includes(ext) && viewUrl) {
            stage.innerHTML = `
                <div class="w-full p-3 flex flex-col items-center justify-center bg-slate-900/5">
                    <img src="${svEscape(viewUrl)}" alt="${svEscape(name)}"
                         class="max-h-[420px] w-auto rounded-xl object-contain shadow-xs">
                </div>`;
        } else if (inlineFrameExts.includes(ext) && viewUrl) {
            const frameSrc = (ext === 'pdf' && !viewUrl.includes('#'))
                ? `${viewUrl}#toolbar=1&navpanes=0`
                : viewUrl;
            stage.innerHTML = `
                <iframe src="${svEscape(frameSrc)}" title="${svEscape(name)}"
                        class="w-full h-[430px] border-0 bg-white"></iframe>`;
        } else if (videoExts.includes(ext) && viewUrl) {
            stage.innerHTML = `
                <div class="w-full p-3 bg-black flex items-center justify-center">
                    <video controls class="max-h-[420px] w-full rounded-xl">
                        <source src="${svEscape(viewUrl)}">
                        Your browser cannot play this video inline.
                    </video>
                </div>`;
        } else if (audioExts.includes(ext) && viewUrl) {
            stage.innerHTML = `
                <div class="w-full p-6 text-center space-y-3">
                    <div class="text-4xl">🎧</div>
                    <div class="font-display font-bold text-sm text-[#0D2B4E] break-all">${svEscape(name)}</div>
                    <audio controls class="w-full max-w-md mx-auto">
                        <source src="${svEscape(viewUrl)}">
                    </audio>
                </div>`;
        } else {
            stage.innerHTML = `
                <div class="w-full p-8 text-center space-y-3">
                    <div class="text-5xl">📄</div>
                    <div class="font-display text-base font-bold text-[#0D2B4E] break-all">${svEscape(name)}</div>
                    <p class="text-xs font-bold text-slate-500 max-w-sm mx-auto">
                        Inline browser preview is not available for <strong>.${svEscape(ext || 'file')}</strong> files. Download it to inspect on your device.
                    </p>
                    <a href="${svEscape(downloadUrl)}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-[#0066D6] hover:bg-[#004FA8] text-white font-display font-bold text-xs shadow-[0_4px_0_#004FA8] transition">
                        ⬇️ Download ${svEscape(name)}
                    </a>
                </div>`;
        }
    }

    function closeSubmissionViewer() {
        const modal = document.getElementById('submissionViewerModal');
        if (!modal) return;
        modal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');

        // Stop any active audio/video playback when closed
        const stage = document.getElementById('sv-preview-stage');
        if (stage) stage.innerHTML = '';
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            const modal = document.getElementById('submissionViewerModal');
            if (modal && !modal.classList.contains('hidden')) {
                closeSubmissionViewer();
            }
        }
    });
</script>