{{--
    Halaman Rules server. Isi diatur admin di menu "Rules" (bagian daftar aturan atau teks bebas Markdown).
    @var \App\Models\Server|null $server
    @var \Illuminate\Support\Collection<int, \App\Models\RuleSection> $sections
--}}
@php
    /** Nomor hanya untuk bagian daftar aturan (01, 02, …); bagian teks bebas tidak bernomor. */
    $sectionNumbers = [];
    $ruleListCount = 0;

    foreach ($sections as $section) {
        if ($section->isRuleList()) {
            $sectionNumbers[$section->id] = ++$ruleListCount;
        }
    }
@endphp

<x-layouts.app :title="'Rules — '.\App\Models\Server::current()?->name" active="rules">
    <div class="mx-auto max-w-5xl px-4 pt-8 pb-20">
        <header class="max-w-2xl">
            <h1 class="font-display text-4xl text-white sm:text-5xl">Rules</h1>
            @if (filled($server?->rules_intro))
                <p class="mt-3 whitespace-pre-line text-iron-300">{{ $server->rules_intro }}</p>
            @endif
            @if ($server?->rules_updated_at)
                <p class="mt-2 text-sm text-iron-500">Terakhir diubah {{ $server->rules_updated_at->locale('id')->translatedFormat('j F Y') }}</p>
            @endif
        </header>

        @if ($sections->isEmpty())
            <p class="mt-10 text-iron-400">Rules belum ditulis. Sementara itu, main yang sopan ya.</p>
        @else
            <div class="mt-10 grid gap-10 lg:grid-cols-[11rem_1fr] lg:gap-14">
                <nav class="hidden lg:block" aria-label="Daftar isi">
                    <ol class="sticky top-20 space-y-1.5 border-l border-white/10 text-sm">
                        @foreach ($sections as $section)
                            <li><a href="#{{ $section->anchor() }}" class="-ml-px block border-l border-transparent pl-4 text-iron-400 hover:border-gold-400 hover:text-white">{{ $section->title }}</a></li>
                        @endforeach
                    </ol>
                </nav>

                <div class="min-w-0 max-w-3xl space-y-14">
                    @foreach ($sections as $section)
                        <section id="{{ $section->anchor() }}" class="scroll-mt-6">
                            <h2 class="flex items-baseline gap-3 border-b border-white/10 pb-3 font-display text-2xl text-white sm:text-3xl">
                                @isset($sectionNumbers[$section->id])
                                    <span class="font-mono text-base text-gold-400">{{ str_pad((string) $sectionNumbers[$section->id], 2, '0', STR_PAD_LEFT) }}</span>
                                @endisset
                                {{ $section->title }}
                            </h2>

                            @if ($section->isRuleList())
                                <ol class="mt-2">
                                    @foreach ($section->ruleItems() as $rule)
                                        <li class="grid grid-cols-[2.25rem_1fr] gap-x-3 py-3">
                                            <span class="font-mono text-sm text-iron-500">{{ $sectionNumbers[$section->id] }}.{{ $loop->iteration }}</span>
                                            <div>
                                                <p class="text-iron-100">{{ $rule['text'] }}</p>
                                                @if ($rule['punishment'])
                                                    <p @class([
                                                        'mt-1 text-sm',
                                                        'text-red-300' => \App\Models\RuleSection::isSeverePunishment($rule['punishment']),
                                                        'text-iron-500' => ! \App\Models\RuleSection::isSeverePunishment($rule['punishment']),
                                                    ])>Sanksi: {{ $rule['punishment'] }}</p>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            @else
                                <div class="news-content mt-4">{{ $section->renderedBody() }}</div>
                            @endif
                        </section>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</x-layouts.app>
