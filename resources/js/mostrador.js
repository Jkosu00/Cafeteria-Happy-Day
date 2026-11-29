import { cartAvailability, scaledStock, stockScale, stockText } from './existencias-mostrador';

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
    const balances = new Map();
    const recipes = new Map();
    const stockStatus = desk.querySelector('[data-pos-stock-status]');
    for (const product of products) {
        recipes.set(product.dataset.item, {
            valid: product.dataset.stockValid === '1',
            factors: Object.entries(JSON.parse(product.dataset.stock)).map(([id, factor]) => [id, scaledStock(factor)]),
        });
        for (const [id, balance] of Object.entries(JSON.parse(product.dataset.balances))) {
            balances.set(id, scaledStock(balance));
        }
    }

    const updateStock = () => {
        const quantities = new Map([...cart].map(([id, row]) => [id, scaledStock(row.quantity.value)]));
        const { valid, remainingByProduct } = cartAvailability(recipes, balances, quantities);
        for (const product of products) {
            const id = product.dataset.item;
            const row = cart.get(id);
            const remaining = remainingByProduct.get(id);
            product.disabled = remaining === 0n;
            product.dataset.stockRemaining = remaining === null ? '' : stockText(remaining);
            const periodic = product.dataset.stockPeriodic === '1';
            const label = remaining === null ? (periodic ? 'Existencia por confirmar' : 'Sin control de stock')
                : remaining === 0n ? (row ? 'Sin saldo adicional' : 'No disponible')
                : stockText(remaining) + (row ? ' más' : ' disponibles') + (periodic ? ' · cobertura parcial' : '');
            const limited = remaining !== null && remaining > 0n && remaining <= 2n * stockScale;
            product.dataset.stockState = remaining === null ? 'unknown' : product.disabled ? 'empty' : limited ? 'low' : 'available';
            product.querySelector('[data-pos-stock]').textContent = limited ? 'Pocas unidades · ' + label : label;
        }
        stockStatus.hidden = valid;
        return valid;
    };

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
        const discounts = [...cart.values()].reduce((sum,row)=>sum+cents(row.discount?.value),0);
        const summary = form.querySelector('[data-pos-discounts]');
        summary.hidden = discounts === 0;
        summary.querySelector('strong').textContent = display(discounts);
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
        const stockValid = updateStock();
        submit.disabled = submitted || !stockValid || !periodOpen || total <= 0 || balance !== 0 || shortage > 0;
        visibleFields(credit,cents(tenders[3].value)>0);
        visibleFields(receiver,documentType?.value === 'credit_fiscal');
    };

    const add = (button, quantity = '1', discount = '0') => {
        const id = button.dataset.item;
        if (cart.has(id)) {
            const field = cart.get(id).quantity;
            field.value = stockText(scaledStock(field.value) + scaledStock(quantity));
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

    const category = desk.querySelector('[data-pos-category]');
    const filterProducts = () => {
        const query = searchable(search.value);
        let matches = 0;
        for (const product of products) {
            product.hidden = !searchable(product.dataset.search).includes(query) || (category.value !== '' && product.dataset.category !== category.value);
            if (!product.hidden) matches++;
        }
        blank.hidden = matches > 0;
    };
    search.addEventListener('input',filterProducts);
    category.addEventListener('change',filterProducts);
    desk.querySelector('.pos-products').addEventListener('click',event => {
        const button = event.target.closest('[data-item]');
        if (!button || button.disabled) return;
        const remaining = button.dataset.stockRemaining;
        add(button, remaining && scaledStock(remaining) < stockScale ? remaining : '1');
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
        if (submitted || !updateStock()) {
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

