for (const form of document.querySelectorAll('[data-daily-form]')) {
    const method=form.querySelector('[data-payment-mode]');
    const row=form.querySelector('[data-credit-date]');
    if (!method || !row) continue;
    const sync=()=>{
        const active=method.value==='credit';
        row.hidden=!active;
        row.querySelector('input').required=active;
        row.querySelector('input').disabled=!active;
    };
    method.addEventListener('change',sync);
    sync();
}

for (const form of document.querySelectorAll('[data-savings-form], [data-period-cost]')) {
    const methods=form.querySelectorAll('[name=method]');
    const sync=()=>{
        const value=form.querySelector('select[name=method]')?.value || form.querySelector('[name=method]:checked')?.value;
        for(const section of form.querySelectorAll('[data-method]')){
            const visible=section.dataset.method.split(' ').includes(value);
            section.hidden=!visible;
            for(const control of section.querySelectorAll('input,select,textarea')) control.disabled=!visible;
        }
    };
    for(const method of methods) method.addEventListener('change',sync);
    sync();
    for (const subgroup of form.querySelectorAll('[data-condition-field]')) {
        const trigger=form.elements.namedItem(subgroup.dataset.conditionField);
        if (!trigger) continue;
        const syncCondition=()=>{subgroup.hidden=trigger.value!==subgroup.dataset.conditionValue;};
        trigger.addEventListener('change',syncCondition);
        syncCondition();
    }
}

if(document.querySelector('[data-hd-chart]')) import('./graficas');

