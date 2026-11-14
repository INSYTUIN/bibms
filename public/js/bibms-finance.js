(function () {
    'use strict';
    var type = document.getElementById('type');
    var budget = document.getElementById('budget_id');
    var field = document.querySelector('[data-expense-budget]');
    if (!type || !budget || !field) return;
    function updateBudgetField() {
        var expense = type.value === 'expense';
        field.hidden = !expense;
        budget.disabled = !expense;
        budget.required = expense;
    }
    type.addEventListener('change', updateBudgetField);
    updateBudgetField();
}());