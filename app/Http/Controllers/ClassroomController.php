<?php

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ClassroomController extends Controller
{
    public function dashboard()
    {
        $user = Auth::user();
        $hasPivotStatus = Schema::hasTable('class_student') && Schema::hasColumn('class_student', 'status');

        if ($user->isTeacher()) {
            $ownedQuery = Classroom::where('teacher_id', $user->id)
                ->with(['quizzes', 'students'])
                ->latest();

            if ($hasPivotStatus) {
                $ownedQuery->withCount([
                    'approvedStudents as students_count',
                    'pendingStudents as pending_students_count',
                ]);
            } else {
                $ownedQuery->withCount('students');
            }

            $ownedClasses = $ownedQuery->get();
            $joinedClasses = collect();

            $classIds = $ownedClasses->pluck('id');
            $recentQuizzes = Quiz::with('classroom')
                ->whereIn('class_id', $classIds)
                ->latest()
                ->take(5)
                ->get();

            $totalStudentsCount = $ownedClasses->sum('students_count');
            $activeClassesCount = $ownedClasses->count();
            $publishedQuizzesCount = Quiz::whereIn('class_id', $classIds)
                ->whereNotNull('published_at')
                ->get()
                ->filter(fn ($q) => $q->isPublished())
                ->count();

            return view('dashboard', compact(
                'ownedClasses',
                'joinedClasses',
                'recentQuizzes',
                'totalStudentsCount',
                'activeClassesCount',
                'publishedQuizzesCount'
            ));
        } else {
            $ownedClasses = collect();
            $joinedQuery = $user->joinedClasses()
                ->with('teacher')
                ->latest();

            if ($hasPivotStatus) {
                $joinedQuery->withCount(['approvedStudents as students_count']);
            } else {
                $joinedQuery->withCount('students');
            }

            $joinedClasses = $joinedQuery->get();

            $approvedClassIds = $joinedClasses
                ->filter(fn ($c) => ($c->pivot->status ?? 'approved') === 'approved')
                ->pluck('id');

            $recentQuizzes = Quiz::with('classroom')
                ->whereIn('class_id', $approvedClassIds)
                ->whereNotNull('published_at')
                ->latest()
                ->get()
                ->filter(fn ($q) => $q->isPublished())
                ->take(5)
                ->values();

            return view('dashboard', compact(
                'ownedClasses',
                'joinedClasses',
                'recentQuizzes'
            ));
        }
    }

    protected function classCodeExists(string $code): bool
    {
        return Classroom::query()
            ->when(Schema::hasColumn('classes', 'class_code'), fn ($q) => $q->orWhere('class_code', $code))
            ->when(Schema::hasColumn('classes', 'code'), fn ($q) => $q->orWhere('code', $code))
            ->exists();
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'            => 'required|string|max:255',
            'subject'         => 'required|string|in:Math,English,math,english',
            'class_code'      => 'nullable|string|alpha_num|min:4|max:12',
            'section'         => 'nullable|string|max:255',
            'schedule_date'   => 'nullable|date',
            'schedule_days'   => 'nullable|array',
            'schedule_days.*' => 'string|in:Mon,Tue,Wed,Thu,Fri,Sat,Sun',
            'start_time'      => 'nullable|date_format:H:i',
            'end_time'        => 'nullable|date_format:H:i|after_or_equal:start_time',
        ]);

        $requestedCode = strtoupper(trim((string) $request->input('class_code', '')));

        if ($requestedCode !== '') {
            if ($this->classCodeExists($requestedCode)) {
                return back()
                    ->withErrors(['class_code' => "The class code \"{$requestedCode}\" is already in use. Click Randomize to generate a new one."])
                    ->withInput();
            }
            $code = $requestedCode;
        } else {
            do {
                $code = strtoupper(Str::random(6));
            } while ($this->classCodeExists($code));
        }

        $attributes = [
            'teacher_id' => Auth::id(),
            'name'       => trim($request->name),
            'subject'    => ucfirst(strtolower(trim($request->subject))),
            'section'    => filled($request->section) ? trim($request->section) : null,
        ];

        if (Schema::hasColumn('classes', 'class_code')) {
            $attributes['class_code'] = $code;
        }
        if (Schema::hasColumn('classes', 'code')) {
            $attributes['code'] = $code;
        }
        if (Schema::hasColumn('classes', 'qr_token')) {
            $attributes['qr_token'] = Str::random(24);
        }
        if (Schema::hasColumn('classes', 'schedule_date')) {
            $attributes['schedule_date'] = filled($request->schedule_date) ? $request->schedule_date : null;
        }
        if (Schema::hasColumn('classes', 'schedule_days')) {
            $days = array_values(array_filter((array) $request->input('schedule_days', [])));
            $attributes['schedule_days'] = !empty($days) ? $days : null;
        }
        if (Schema::hasColumn('classes', 'start_time')) {
            $attributes['start_time'] = filled($request->start_time) ? $request->start_time : null;
        }
        if (Schema::hasColumn('classes', 'end_time')) {
            $attributes['end_time'] = filled($request->end_time) ? $request->end_time : null;
        }

        Classroom::create($attributes);

        return redirect()->route('subjects.index')->with('success', 'Classroom created successfully! Class Code: ' . $code);
    }

    protected function enrollStudentInClassroom(User $user, Classroom $classroom)
    {
        if (!$user->isStudent()) {
            return redirect()->route('dashboard')->with('error', 'Only student accounts can join classrooms.');
        }

        $hasPivotStatus = Schema::hasTable('class_student') && Schema::hasColumn('class_student', 'status');
        $existingPivot = $classroom->students()->where('users.id', $user->id)->first();

        if ($existingPivot) {
            $currentStatus = $hasPivotStatus ? ($existingPivot->pivot->status ?? 'approved') : 'approved';
            if ($currentStatus === 'pending') {
                return redirect()->route('dashboard')
                    ->with('error', "Your join request for {$classroom->name} is already pending teacher approval.");
            }

            return redirect()->route('subjects.show', $classroom->id)
                ->with('success', "You are already enrolled in {$classroom->name}!");
        }

        $sectionMatches = $classroom->matchesStudentSection($user);

        if (!$hasPivotStatus || $sectionMatches) {
            $pivotData = ['joined_at' => now()];
            if ($hasPivotStatus) {
                $pivotData['status'] = 'approved';
                $pivotData['validated_at'] = now();
            }

            $user->joinedClasses()->syncWithoutDetaching([
                $classroom->id => $pivotData,
            ]);

            return redirect()->route('subjects.show', $classroom->id)
                ->with('success', "Successfully joined {$classroom->name}!");
        }

        // Section mismatch -> place in pending status for teacher approval
        $user->joinedClasses()->syncWithoutDetaching([
            $classroom->id => [
                'status'    => 'pending',
                'joined_at' => now(),
            ],
        ]);

        $studentSec = filled($user->section) ? $user->section : 'None set';

        return redirect()->route('dashboard')->with(
            'error',
            "Section validation notice: {$classroom->name} is assigned to section \"{$classroom->section}\", while your profile section is \"{$studentSec}\". Your enrollment request has been sent to the teacher for approval."
        );
    }

    public function join(Request $request)
    {
        $request->validate([
            'class_code' => 'required|string',
        ]);

        $inputCode = strtoupper(trim($request->class_code));
        $classroom = Classroom::query()
            ->when(Schema::hasColumn('classes', 'class_code'), fn ($q) => $q->orWhere('class_code', $inputCode))
            ->when(Schema::hasColumn('classes', 'code'), fn ($q) => $q->orWhere('code', $inputCode))
            ->first();

        if (!$classroom) {
            return back()
                ->withErrors(['class_code' => 'Invalid class code. Please check and try again.'])
                ->with('error', 'Invalid class code. Please check and try again.');
        }

        return $this->enrollStudentInClassroom(Auth::user(), $classroom);
    }

    public function joinByQr(Request $request, string $token)
    {
        $cleanToken = trim($token);

        $classroom = Classroom::query()
            ->when(Schema::hasColumn('classes', 'qr_token'), fn ($q) => $q->where('qr_token', $cleanToken))
            ->when(Schema::hasColumn('classes', 'class_code'), fn ($q) => $q->orWhere('class_code', strtoupper($cleanToken)))
            ->when(Schema::hasColumn('classes', 'code'), fn ($q) => $q->orWhere('code', strtoupper($cleanToken)))
            ->first();

        if (!$classroom) {
            return redirect()->route('dashboard')
                ->with('error', 'Invalid or expired classroom QR invite link.');
        }

        return $this->enrollStudentInClassroom(Auth::user(), $classroom);
    }

    public function approveStudent(Classroom $classroom, User $student)
    {
        $this->authorizeClassroomOwner($classroom);

        if (Schema::hasTable('class_student') && Schema::hasColumn('class_student', 'status')) {
            $classroom->students()->updateExistingPivot($student->id, [
                'status'       => 'approved',
                'validated_by' => Auth::id(),
                'validated_at' => now(),
            ]);
        }

        return back()->with('success', "Approved {$student->first_name} {$student->last_name} into {$classroom->name}!");
    }

    public function rejectStudent(Classroom $classroom, User $student)
    {
        $this->authorizeClassroomOwner($classroom);

        $classroom->students()->detach($student->id);

        return back()->with('success', "Declined enrollment request from {$student->first_name} {$student->last_name}.");
    }

    public function removeStudent(Classroom $classroom, User $student)
    {
        $this->authorizeClassroomOwner($classroom);

        $classroom->students()->detach($student->id);

        $studentName = trim("{$student->first_name} {$student->last_name}") ?: 'Student';

        return back()->with('success', "{$studentName} has been removed from {$classroom->name}.");
    }

    public function leave(Classroom $classroom)
    {
        $user = Auth::user();
        abort_unless($user && $user->isStudent(), 403);

        $classroom->students()->detach($user->id);

        return redirect()
            ->route('subjects.index')
            ->with('success', "You have left {$classroom->name}.");
    }

    public function show(Classroom $classroom)
    {
        $user = Auth::user();

        if ($user->isTeacher() && $classroom->teacher_id !== $user->id) {
            abort(403);
        }

        if ($user->isStudent()) {
            $membership = $user->joinedClasses()->where('classes.id', $classroom->id)->first();
            if (!$membership) {
                abort(403);
            }
            if (($membership->pivot->status ?? 'approved') === 'pending') {
                return redirect()->route('dashboard')
                    ->with('error', "Your enrollment in {$classroom->name} is awaiting teacher approval.");
            }
        }

        if ($user->isStudent()) {
            $classroom->load([
                'teacher',
                'students',
                'quizzes' => fn ($q) => $q->whereNotNull('published_at')->latest(),
                'modules',
            ]);
            $classroom->setRelation(
                'quizzes',
                $classroom->quizzes->filter(fn ($q) => $q->isPublished())->values()
            );
        } else {
            $classroom->load(['teacher', 'students', 'quizzes', 'modules']);
        }

        return view('classes.show', compact('classroom'));
    }

    protected function authorizeClassroomOwner(Classroom $classroom): void
    {
        $user = auth()->user();

        if (!$user || !in_array($user->role, ['teacher', 'admin'], true) || ($user->role !== 'admin' && (int) $classroom->teacher_id !== (int) $user->id)) {
            abort(403, 'You are not authorized to modify or delete this classroom.');
        }
    }

    protected function generateUniqueClassCode(): string
    {
        do {
            $code = strtoupper(Str::random(6));
        } while ($this->classCodeExists($code));

        return $code;
    }

    public function edit(Classroom $classroom)
    {
        $this->authorizeClassroomOwner($classroom);

        return view('classes.edit', compact('classroom'));
    }

    public function update(Request $request, Classroom $classroom)
    {
        $this->authorizeClassroomOwner($classroom);

        $validated = $request->validate([
            'name'            => 'required|string|max:150',
            'subject'         => 'required|string|in:Math,English,General,math,english,general',
            'grade_level'     => 'nullable|string|max:50',
            'section'         => 'nullable|string|max:100',
            'description'     => 'nullable|string|max:1000',
            'schedule_date'   => 'nullable|date',
            'schedule_days'   => 'nullable|array',
            'schedule_days.*' => 'string|in:Mon,Tue,Wed,Thu,Fri,Sat,Sun',
            'start_time'      => 'nullable|date_format:H:i',
            'end_time'        => 'nullable|date_format:H:i|after_or_equal:start_time',
        ]);

        $classroom->name = trim($validated['name']);

        if (Schema::hasColumn('classes', 'subject')) {
            $classroom->subject = ucfirst(strtolower(trim($validated['subject'])));
        }
        if (Schema::hasColumn('classes', 'grade_level')) {
            $classroom->grade_level = filled($validated['grade_level'] ?? null) ? trim($validated['grade_level']) : null;
        }
        if (Schema::hasColumn('classes', 'section')) {
            $classroom->section = filled($validated['section'] ?? null) ? trim($validated['section']) : null;
        }
        if (Schema::hasColumn('classes', 'description')) {
            $classroom->description = filled($validated['description'] ?? null) ? trim($validated['description']) : null;
        }
        if (Schema::hasColumn('classes', 'schedule_date')) {
            $classroom->schedule_date = filled($validated['schedule_date'] ?? null) ? $validated['schedule_date'] : null;
        }
        if (Schema::hasColumn('classes', 'schedule_days')) {
            $days = array_values(array_filter((array) ($validated['schedule_days'] ?? [])));
            $classroom->schedule_days = !empty($days) ? $days : null;
        }
        if (Schema::hasColumn('classes', 'start_time')) {
            $classroom->start_time = filled($validated['start_time'] ?? null) ? $validated['start_time'] : null;
        }
        if (Schema::hasColumn('classes', 'end_time')) {
            $classroom->end_time = filled($validated['end_time'] ?? null) ? $validated['end_time'] : null;
        }

        $classroom->save();

        return redirect()
            ->route('subjects.show', $classroom->id)
            ->with('success', 'Classroom details & schedule updated successfully!');
    }

    public function regenerateCode(Classroom $classroom)
    {
        $this->authorizeClassroomOwner($classroom);

        $newCode = $this->generateUniqueClassCode();

        if (Schema::hasColumn('classes', 'class_code')) {
            $classroom->class_code = $newCode;
        }
        if (Schema::hasColumn('classes', 'code')) {
            $classroom->code = $newCode;
        }
        if (Schema::hasColumn('classes', 'qr_token')) {
            $classroom->qr_token = Str::random(24);
        }

        $classroom->save();

        return redirect()
            ->route('subjects.show', $classroom->id)
            ->with('success', "New classroom join code & QR link generated: {$newCode}");
    }

    public function destroy(Classroom $classroom)
    {
        $this->authorizeClassroomOwner($classroom);

        $classroomName = $classroom->name;

        if (method_exists($classroom, 'students')) {
            $classroom->students()->detach();
        }

        $classroom->delete();

        return redirect()
            ->route('subjects.index')
            ->with('success', "Classroom \"{$classroomName}\" has been deleted.");
    }
}