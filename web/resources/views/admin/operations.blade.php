<x-layout title="Operations inbox">
    <div class="page workspace-page">
        <p class="eyebrow">Admin operations</p>
        <h1>Operations inbox</h1>
        <p>Open a queue to review work assigned to your role.</p>

        <div class="case-grid">
            @foreach ($queues as [$title, $description, $url, $count])
                <section class="workflow-panel">
                    <h2><a class="inline-link" href="{{ $url }}">{{ $title }}</a></h2>
                    <p>{{ $description }}</p>
                    @if ($count !== null)
                        <p>{{ trans_choice('{0} No items awaiting action|{1} 1 item awaiting action|[2,*] :count items awaiting action', $count) }}</p>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</x-layout>
