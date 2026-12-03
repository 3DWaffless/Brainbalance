@props(['file' => '', 'name' => ''])
@php
    $source = trim((string) ($name ?: $file));
    $cleanPath = parse_url($source, PHP_URL_PATH) ?: $source;
    $ext = strtoupper(pathinfo($cleanPath, PATHINFO_EXTENSION) ?: 'FILE');

    $badgeStyle = match ($ext) {
        'PDF'                         => 'bg-rose-100 text-rose-800 border-rose-300',
        'DOC', 'DOCX'                 => 'bg-sky-100 text-sky-800 border-sky-300',
        'XLS', 'XLSX', 'CSV'          => 'bg-emerald-100 text-emerald-800 border-emerald-300',
        'PPT', 'PPTX'                 => 'bg-orange-100 text-orange-800 border-orange-300',
        'PNG', 'JPG', 'JPEG', 'WEBP', 'GIF' => 'bg-purple-100 text-purple-800 border-purple-300',
        'MP4', 'WEBM', 'MOV'          => 'bg-cyan-100 text-cyan-800 border-cyan-300',
        'ZIP', 'RAR', '7Z'            => 'bg-amber-100 text-amber-900 border-amber-300',
        default                       => 'bg-slate-100 text-slate-700 border-slate-300',
    };
@endphp
<span {{ $attributes->merge(['class' => "inline-flex items-center px-2 py-0.5 rounded-md border text-[10px] font-black uppercase tracking-wider shrink-0 {$badgeStyle}"]) }}>
    {{ $ext }}
</span>