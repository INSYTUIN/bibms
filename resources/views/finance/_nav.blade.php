<nav class="dash-subnav" aria-label="Finance navigation">
    @foreach (['finance.index' => ['Overview', request()->routeIs('finance.index')], 'finance.budgets.index' => ['Budgets', request()->routeIs('finance.budgets.*')], 'finance.transactions.index' => ['Ledger', request()->routeIs('finance.transactions.*')], 'projects.index' => ['Projects', request()->routeIs('projects.*')]] as $route => [$label, $active])
        <a @class(['dash-button', 'dash-button-primary' => $active, 'dash-button-secondary' => ! $active]) href="{{ route($route) }}" @if ($active) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>