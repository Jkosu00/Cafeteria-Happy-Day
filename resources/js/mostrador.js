const display = money => 'USD ' + (money / 100).toFixed(2);
const scaled = (value, places) => {
    const [whole, fraction = ''] = String(value ?? '').split('.');
    return (Number(whole) || 0) * 10 ** places + Number((fraction + '0'.repeat(places)).slice(0,places));
};
const cents = value => scaled(value,2);
const searchable = value => value.normalize('NFD').replace(/\p{Diacritic}/gu,'').toLowerCase().trim();

for (const desk of document.querySelectorAll('[data-pos]')) {
    const form = desk.querySelector('[data-pos-form]');
    const products = [...desk.querySelectorAll('[data-item]')];
    const productMap = new Map(products.map(item => [item.dataset.item,item]));
    const search = desk.querySelector('[data-pos-search]');
    const blank = desk.querySelector('[data-pos-empty]');
    const lines = form.querySelector('[data-pos-lines]');
    const template = desk.querySelector('[data-pos-line]');
    const tenders = [...form.querySelectorAll('[data-pos-tender]')];
    const receipt = form.querySelector('[data-pos-received]');
    const cashField = form.querySelector('[data-pos-cash-field]');
    const paymentStatus = form.querySelector('[data-pos-balance]');
    const submit = form.querySelector('[data-pos-submit]');
    const periodOpen = desk.dataset.periodOpen === '1';
    const credit = form.querySelector('[data-pos-credit]');
    const receiver = form.querySelector('[data-pos-receiver]');
    const documentType = form.querySelector('[data-pos-document]');
    let total = 0;
    let next = 0;
    let submitted = false;
    const restored = Object.values(JSON.parse(desk.dataset.restore));
    let cashMode = restored.length === 0;
    const cart = new Map();

    const visibleFields = (group, show) => {
        if (!group) return;
        group.hidden = !show;
        for (const input of group.querySelectorAll('input')) {
            input.disabled = !show;
            input.required = show;
        }
    };

    const update = () => {
        total = [...cart.values()].reduce((sum, row) => sum + Math.max(0,Math.floor((row.price * scaled(row.quantity.value,4) + 5000) / 10000) - cents(row.discount?.value)),0);
        if (cashMode) tenders[0].value = (total / 100).toFixed(2);
        const applied = tenders.reduce((sum,tender) => sum+cents(tender.value),0);
        const appliedCash = cents(tenders[0].value);
        const received = appliedCash === 0 || receipt.value === '' ? appliedCash : cents(receipt.value);
        const balance = total - applied;
        const shortage = appliedCash - received;
        let message = 'Pago distribuido';
        if (!periodOpen) message = 'Abre el período contable para cobrar.';
        else if (total <= 0) message = 'Agrega un producto para calcular el pago.';
        else if (balance > 0) message = 'Falta aplicar ' + display(balance);
        else if (balance < 0) message = 'Exceso aplicado de ' + display(-balance);
        else if (shortage > 0) message = 'Falta recibir ' + display(shortage) + ' en efectivo';

        receipt.disabled = cashField.hidden = appliedCash === 0;
        form.querySelector('[data-pos-total]').textContent = display(total);
        form.querySelector('[data-pos-change]').textContent = display(Math.max(0,received-appliedCash));
        if (paymentStatus.textContent !== message) paymentStatus.textContent = message;
        form.querySelector('[data-pos-cart-empty]').hidden = cart.size > 0;
        submit.disabled = submitted || !periodOpen || total <= 0 || balance !== 0 || shortage > 0;
        visibleFields(credit,cents(tenders[3].value)>0);
        visibleFields(receiver,documentType?.value === 'credit_fiscal');
    };

    const add = (button, quantity = 1, discount = '0') => {
        const id = button.dataset.item;
        if (cart.has(id)) {
            const field = cart.get(id).quantity;
            field.value = Number(field.value)+1;
            update();
            return;
        }
        const row = template.content.firstElementChild.cloneNode(true);
        const prefix = 'lines[' + next + ']';
        next += 1;
        const quantityField = row.querySelector('[data-pos-quantity]');
        quantityField.name = prefix+'[quantity]';
        quantityField.value = quantity;
        quantityField.setAttribute('aria-label','Cantidad de '+button.dataset.name);
        const discountField = row.querySelector('[data-pos-discount]');
        if (discountField) {
            discountField.name = prefix+'[discount]';
            discountField.value = discount;
            discountField.setAttribute('aria-label','Descuento de '+button.dataset.name);
        }
        const item = row.querySelector('[data-pos-item]');
        item.name = prefix+'[item]';
        item.value = id;
        const version = row.querySelector('[data-pos-version]');
        version.name = prefix+'[version]';
        version.value = button.dataset.version;
        row.querySelector('[data-pos-line-name]').textContent = button.dataset.name;
        row.querySelector('[data-pos-line-price]').textContent = display(Number(button.dataset.price));
        const remove = row.querySelector('[data-pos-remove]');
        remove.setAttribute('aria-label','Quitar '+button.dataset.name);
        remove.addEventListener('click',() => {
            cart.delete(id);
            row.remove();
            button.focus();
            update();
        });
        lines.append(row);
        cart.set(id,{quantity:quantityField,discount:discountField,price:Number(button.dataset.price)});
        update();
    };

    search.addEventListener('input',() => {
        const query = searchable(search.value);
        let matches = 0;
        for (const product of products) {
            product.hidden = !searchable(product.dataset.search).includes(query);
            if (!product.hidden) matches++;
        }
        blank.hidden = matches > 0;
    });
    desk.querySelector('.pos-products').addEventListener('click',event => {
        const button = event.target.closest('[data-item]');
        if (button) add(button);
    });
    form.addEventListener('input',event => {
        if (event.target.matches('[data-pos-tender]')) cashMode = false;
        update();
    });
    documentType?.addEventListener('change',update);
    form.querySelector('[data-fill-cash]').addEventListener('click',()=> {
        for (const tender of tenders) tender.value = 0;
        cashMode = true;
        update();
    });
    form.querySelector('[data-fill-card]').addEventListener('click',()=> {
        for (const tender of tenders) tender.value = 0;
        tenders[1].value = (total / 100).toFixed(2);
        receipt.value = '';
        cashMode = false;
        update();
    });
    form.addEventListener('invalid', event => {
        const details = event.target.closest('details');
        if (details) details.open = true;
    }, true);
    form.addEventListener('submit', event => {
        if (submitted) {
            event.preventDefault();
            return;
        }
        submitted = true;
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        submitted = false;
        submit.textContent = 'Cobrar';
        update();
    });
    window.addEventListener('beforeunload',event => {
        if (submitted || cart.size === 0) return;
        event.preventDefault();
        event.returnValue = '';
    });
    for (const line of restored) {
        const button = productMap.get(String(line.item));
        if (button) add(button,line.quantity,line.discount);
    }
    update();
}

