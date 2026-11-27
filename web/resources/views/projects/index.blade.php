<x-layout title="Projects">
    <div class="page workflow-page">
        <header class="workflow-heading"><h1>Projects</h1><p>Plan materials and quantities for each build.</p></header>
        <x-validation-summary />
        <div class="case-grid">
            <section class="workflow-panel">
                <h2>Your projects</h2>
                <ul class="history-list">
                    @forelse($projects as $project)
                        <li><a class="back-link" href="{{ route('buyer.projects.show', $project) }}">{{ $project->name }}</a></li>
                    @empty
                        <li>No projects yet.</li>
                    @endforelse
                </ul>
                {{ $projects->links() }}
            </section>
            <section class="workflow-panel">
                <h2>Create a project</h2>
                <form method="post" action="{{ route('buyer.projects.store') }}">
                    @csrf
                    <x-form-field name="name" label="Project name" maxlength="180" required />
                    <button class="button button-primary">Create project</button>
                </form>
            </section>
        </div>
    </div>
</x-layout>
