/**
 * POS (Punto de Venta) - ERP TUMI
 * Módulo blindado, armonizado y accesible.
 * CORREGIDO: Impresión forzada con el diseño del Editor de Tickets desde localStorage.
 */

const API_BASE = '/erp_db/public/api/';
let currentCart = [];
let currentTaxMode = 'exempt';
let selectedCustomer = null;
let currentDiscount = 0;
let currentPayments = [];
let cashSessionId = null;
let cashRegisterId = null;
let branchId = null;
let warehouseId = null;
let productsCache = [];
let currentViewMode = 'list';

document.addEventListener('DOMContentLoaded', function() {
    console.log('🟢 [POS] Iniciando sistema blindado, armonizado y accesible...');
    loadCashSession();
    loadProducts();
    loadCustomers();
    attachGlobalListeners();
    renderProductView();
    renderCart();
    setupViewToggles();
    setupGlobalKeyListeners();
    updatePayButtonText();
    setupModeListener();
    setupPaymentModalListener();
});

function loadCashSession() {
    const token = getToken();
    const user = Auth.getUser();
    if (!user) {
        window.location.href = 'index.html';
        return;
    }
    branchId = user.default_branch_id;
    warehouseId = user.default_warehouse_id;

    if (!branchId || branchId === 0) {
        showNotification('⚠️ El usuario no tiene una Sucursal por defecto configurada. Vaya a Usuarios y seleccione una.', 'error');
        return;
    }

    fetch(API_BASE + 'cash/sessions', { headers: { 'Authorization': 'Bearer ' + token } })
    .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
    .then(data => {
        if (data.success === true) {
            const openSession = (data.data || []).find(s => s.status === 'open');
            if (openSession) {
                cashSessionId = openSession.id;
                cashRegisterId = openSession.cash_register_id;
                console.log('✅ [POS] Caja abierta ID:', cashSessionId, ' | Caja registradora ID:', cashRegisterId);
            } else {
                showNotification('No hay caja abierta. Redirigiendo.', 'warning');
                setTimeout(() => { window.location.href = '/erp_db/public/cash.html'; }, 500);
            }
        } else {
            showNotification('Error al validar caja', 'error');
            setTimeout(() => { window.location.reload(); }, 1500);
        }
    })
    .catch(() => { window.location.href = '/erp_db/public/cash.html'; });
}

function getToken() { return localStorage.getItem('erp_tumi_bearer') || null; }

function loadProducts() {
    const token = getToken();
    const container = document.getElementById('productsGrid');
    if (!container) return;
    container.innerHTML = '<p class="empty-state">⏳ Cargando productos...</p>';

    fetch(API_BASE + 'products?limit=500', { headers: { 'Authorization': 'Bearer ' + token } })
    .then(res => {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
    })
    .then(data => {
        if (data.success === true) {
            productsCache = data.data || [];
            if (productsCache.length === 0) {
                container.innerHTML = '<p class="empty-state" style="color:var(--warning);">📦 No hay productos en el sistema.</p>';
                return;
            }
            renderProductView();
        } else {
            container.innerHTML = '<p class="empty-state" style="color:var(--danger);">❌ Error interno del servidor (500).</p>';
        }
    })
    .catch(err => {
        console.error('🔴 [POS] Error de red:', err);
        container.innerHTML = '<p class="empty-state" style="color:var(--danger);">❌ No se pudo conectar con el servidor.</p>';
    });
}

function loadCustomers() {
    const token = getToken();
    fetch(API_BASE + 'customers', { headers: { 'Authorization': 'Bearer ' + token } })
    .then(res => res.json())
    .then(data => {
        if (data.success === true) {
            window.customerList = data.data || [];
            const select = document.getElementById('customerSelect');
            if (select) {
                select.innerHTML = '<option value="">Sin cliente (Consumidor Final)</option>' + 
                    window.customerList.map(c => `<option value="${c.id}">${c.name}</option>`).join('');
                if (window.customerList.length > 0) {
                    select.value = window.customerList[0].id;
                    selectedCustomer = window.customerList[0].id;
                }
            }
        }
    });
}

function renderProductView() {
    const container = document.getElementById('productsGrid');
    if (!container) return;
    container.innerHTML = '';
    if (productsCache.length === 0) {
        container.innerHTML = '<p class="empty-state">No hay productos para mostrar.</p>';
        return;
    }
    if (currentViewMode === 'list') renderProductList(container);
    else renderProductGrid(container);
}

function renderProductGrid(container) {
    const fragment = document.createDocumentFragment();
    productsCache.forEach(product => {
        const card = document.createElement('div');
        card.className = 'product-card';
        card.dataset.id = product.id;
        card.setAttribute('tabindex', '0');
        card.setAttribute('role', 'button');
        const price = parseFloat(product.retail_price || 0).toFixed(2);
        card.innerHTML = `
            <div class="product-image">📦</div>
            <div class="product-name">${product.name}</div>
            <div class="product-price">S/ ${price}</div>
            <div class="product-stock" style="font-size:0.75rem; color:var(--text-secondary); margin-top:5px;">
                Stock Fiscal: ${product.stock_official || 0} | Interno: ${product.stock_internal || 0}
            </div>
        `;
        card.addEventListener('click', () => selectProduct(product.id));
        card.addEventListener('keydown', function(e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); selectProduct(product.id); } });
        fragment.appendChild(card);
    });
    container.appendChild(fragment);
}

function renderProductList(container) {
    const table = document.createElement('table');
    table.className = 'product-list-table';
    table.innerHTML = `
        <thead>
            <tr>
                <th>Código</th>
                <th>Nombre</th>
                <th>Unidad</th>
                <th>Precio</th>
                <th>Stock (Fiscal/Interno)</th>
                <th>Acción</th>
            </tr>
        </thead>
        <tbody></tbody>
    `;
    const tbody = table.querySelector('tbody');
    productsCache.forEach(product => {
        const price = parseFloat(product.retail_price || 0).toFixed(2);
        const row = document.createElement('tr');
        row.setAttribute('tabindex', '0');
        row.setAttribute('role', 'button');
        row.innerHTML = `
            <td>${product.sku || product.barcode || '-'}</td>
            <td>${product.name}</td>
            <td>${product.unit_name || 'Unidad'}</td>
            <td>S/ ${price}</td>
            <td>${product.stock_official || 0} / ${product.stock_internal || 0}</td>
            <td><button class="btn btn-sm btn-primary" onclick="selectProduct(${product.id})">Agregar</button></td>
        `;
        row.addEventListener('click', () => selectProduct(product.id));
        row.addEventListener('keydown', function(e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); selectProduct(product.id); } });
        tbody.appendChild(row);
    });
    container.appendChild(table);
}

function setupViewToggles() {
    document.querySelectorAll('.btn-toggle').forEach(btn => {
        btn.addEventListener('click', function(e) {
            document.querySelectorAll('.btn-toggle').forEach(b => {
                b.style.background = 'transparent';
                b.style.color = 'var(--text-secondary)';
            });
            this.style.background = 'var(--primary)';
            this.style.color = 'white';
            switchView(this.dataset.view);
        });
    });
}

function switchView(mode) { currentViewMode = mode; renderProductView(); }

function searchProducts(query) {
    if (!query || query.trim() === '') {
        productsCache = productsCacheBackup || productsCache;
        renderProductView();
        return;
    }
    const token = getToken();
    fetch(API_BASE + 'products/search?q=' + encodeURIComponent(query), { headers: { 'Authorization': 'Bearer ' + token } })
    .then(res => res.json())
    .then(data => {
        if (data.success === true) {
            if (!productsCacheBackup) productsCacheBackup = productsCache;
            productsCache = data.data || [];
            renderProductView();
        }
    });
}

let productsCacheBackup = null;

function selectProduct(productId) {
    const product = productsCache.find(p => p.id === productId);
    if (!product) return;
    fetchEquivalenciesByProduct(productId).then(equivalences => {
        if (equivalences && equivalences.length > 0) {
            showEquivalencySelector(product, equivalences);
        } else {
            addToCart(product, 1, product.base_unit_id, product.unit_name || 'Unidad', 'retail', parseFloat(product.retail_price || 0), product.stock_official, product.stock_internal, 1);
        }
    }).catch(err => {
        console.warn('Error al cargar equivalencias, se agrega por defecto:', err);
        addToCart(product, 1, product.base_unit_id, product.unit_name || 'Unidad', 'retail', parseFloat(product.retail_price || 0), product.stock_official, product.stock_internal, 1);
    });
}

async function fetchEquivalenciesByProduct(productId) {
    const token = getToken();
    try {
        const response = await fetch(API_BASE + `products/${productId}/equivalencies`, { headers: { 'Authorization': 'Bearer ' + token } });
        if (!response.ok) return [];
        const data = await response.json();
        return (data.success && data.data) ? (data.data.equivalencies || []) : [];
    } catch (e) { return []; }
}

async function getStockInAllUnits(productId) {
    const token = getToken();
    try {
        const response = await fetch(API_BASE + `products/${productId}/stock-units?warehouse_id=${warehouseId}`, { headers: { 'Authorization': 'Bearer ' + token } });
        if (!response.ok) return null;
        const data = await response.json();
        return data.success ? data.data : null;
    } catch (e) { return null; }
}

async function showEquivalencySelector(product, equivalences) {
    const modal = document.getElementById('equiv-modal');
    const content = document.getElementById('equiv-content');
    if (!modal) return;

    content.innerHTML = '<p class="empty-state">⏳ Cargando stock y precios...</p>';
    modal.style.display = 'flex';

    const stockData = await getStockInAllUnits(product.id);
    let stockMap = {};
    if (stockData) {
        stockMap[product.base_unit_id] = {
            stock_official: stockData.base_unit_stock?.official || 0,
            stock_internal: stockData.base_unit_stock?.internal || 0
        };
        (stockData.equivalencies || []).forEach(eq => {
            stockMap[eq.unit_id] = {
                stock_official: eq.stock_official || 0,
                stock_internal: eq.stock_internal || 0
            };
        });
    }

    let html = `<h3 style="text-align:center;">${product.name}</h3><div class="equiv-list" style="display:flex; flex-direction:column; gap:1.5rem;">`;
    
    equivalences.forEach(eq => {
        const unitStock = stockMap[eq.alternative_unit_id] || { stock_official: 0, stock_internal: 0 };
        html += `
            <div style="background:#f8fafc; padding:1rem; border-radius:var(--radius); border:1px solid var(--border);">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.5rem;">
                    <div>
                        <strong>${eq.unit_name}</strong> (Factor: ${eq.conversion_factor})<br>
                        <span style="font-size:0.75rem; color:var(--text-secondary);">Stock: ${parseFloat(unitStock.stock_official || 0).toFixed(2)} (F) / ${parseFloat(unitStock.stock_internal || 0).toFixed(2)} (I)</span>
                    </div>
                </div>
                <div style="display:flex; gap:0.5rem; flex-wrap:wrap; margin-top:0.5rem;">
                    <button class="btn btn-sm btn-primary" onclick="addToCartById(${product.id}, 1, ${eq.alternative_unit_id}, '${eq.unit_name}', 'retail', ${parseFloat(eq.retail_price || 0)}, ${unitStock.stock_official}, ${unitStock.stock_internal}, ${eq.conversion_factor})" style="flex:1; text-align:center;">Público<br>S/ ${parseFloat(eq.retail_price || 0).toFixed(2)}</button>
                    <button class="btn btn-sm btn-success" onclick="addToCartById(${product.id}, 1, ${eq.alternative_unit_id}, '${eq.unit_name}', 'wholesale', ${parseFloat(eq.wholesale_price || 0)}, ${unitStock.stock_official}, ${unitStock.stock_internal}, ${eq.conversion_factor})" style="flex:1; text-align:center;">Mayorista<br>S/ ${parseFloat(eq.wholesale_price || 0).toFixed(2)}</button>
                    <button class="btn btn-sm btn-warning" onclick="addToCartById(${product.id}, 1, ${eq.alternative_unit_id}, '${eq.unit_name}', 'credit', ${parseFloat(eq.credit_price || 0)}, ${unitStock.stock_official}, ${unitStock.stock_internal}, ${eq.conversion_factor})" style="flex:1; text-align:center;">Crédito<br>S/ ${parseFloat(eq.credit_price || 0).toFixed(2)}</button>
                </div>
            </div>
        `;
    });
    
    const baseStock = stockMap[product.base_unit_id] || { stock_official: 0, stock_internal: 0 };
    html += `
        <div style="background:#f8fafc; padding:1rem; border-radius:var(--radius); border:1px solid var(--border);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.5rem;">
                <div>
                    <strong>Unidad Base</strong><br>
                    <span style="font-size:0.75rem; color:var(--text-secondary);">Stock: ${parseFloat(baseStock.stock_official || 0).toFixed(2)} (F) / ${parseFloat(baseStock.stock_internal || 0).toFixed(2)} (I)</span>
                </div>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap; margin-top:0.5rem;">
                <button class="btn btn-sm btn-primary" onclick="addToCartById(${product.id}, 1, ${product.base_unit_id}, '${product.unit_name || 'Unidad Base'}', 'retail', ${parseFloat(product.retail_price || 0)}, ${baseStock.stock_official}, ${baseStock.stock_internal}, 1)" style="flex:1; text-align:center;">Público<br>S/ ${parseFloat(product.retail_price || 0).toFixed(2)}</button>
                <button class="btn btn-sm btn-success" onclick="addToCartById(${product.id}, 1, ${product.base_unit_id}, '${product.unit_name || 'Unidad Base'}', 'wholesale', ${parseFloat(product.wholesale_price || 0)}, ${baseStock.stock_official}, ${baseStock.stock_internal}, 1)" style="flex:1; text-align:center;">Mayorista<br>S/ ${parseFloat(product.wholesale_price || 0).toFixed(2)}</button>
                <button class="btn btn-sm btn-warning" onclick="addToCartById(${product.id}, 1, ${product.base_unit_id}, '${product.unit_name || 'Unidad Base'}', 'credit', ${parseFloat(product.credit_price || 0)}, ${baseStock.stock_official}, ${baseStock.stock_internal}, 1)" style="flex:1; text-align:center;">Crédito<br>S/ ${parseFloat(product.credit_price || 0).toFixed(2)}</button>
            </div>
        </div>
    `;
    html += `</div>`;
    content.innerHTML = html;
}

window.addToCartById = function(productId, quantity, unitId, unitName, priceType, price, stockOfficial, stockInternal, conversionFactor) {
    const product = productsCache.find(p => p.id === productId);
    if (!product) { showNotification('Producto no encontrado en la memoria', 'error'); return; }
    addToCart(product, quantity, unitId, unitName, priceType, price, stockOfficial, stockInternal, conversionFactor);
};

function addToCart(product, quantity, unitId, unitName, priceType, price, stockOfficial, stockInternal, conversionFactor = 1) {
    const existingItem = currentCart.find(item => item.product_id === product.id && item.unit_id === unitId);
    if (existingItem) {
        existingItem.quantity += quantity;
        existingItem.price = parseFloat(price) || 0;
        existingItem.price_type = priceType;
        existingItem.stock_official = stockOfficial;
        existingItem.stock_internal = stockInternal;
        existingItem.conversion_factor = conversionFactor;
    } else {
        currentCart.push({
            product_id: product.id,
            product_name: product.name,
            unit_id: unitId,
            unit_name: unitName || 'Unidad',
            price_type: priceType || 'retail',
            quantity: quantity,
            price: parseFloat(price) || 0,
            discount: 0,
            stock_official: parseFloat(stockOfficial) || 0,
            stock_internal: parseFloat(stockInternal) || 0,
            conversion_factor: conversionFactor || 1
        });
    }
    closeEquivModal();
    renderCart();
    showNotification('Producto agregado', 'success');
}

function removeFromCart(index) { currentCart.splice(index, 1); renderCart(); }

function updateCartQuantity(index, newQuantity) {
    if (newQuantity <= 0) { removeFromCart(index); return; }
    currentCart[index].quantity = newQuantity;
    renderCart();
}

function updateCartPrice(index, newPrice) {
    const parsedPrice = parseFloat(newPrice);
    if (isNaN(parsedPrice) || parsedPrice < 0) return;
    currentCart[index].price = parsedPrice;
    renderCart();
}

function applyDiscount(percent) {
    currentDiscount = parseFloat(percent) || 0;
    renderCart();
    showNotification('Descuento aplicado: ' + currentDiscount + '%', 'info');
}

function clearCart() {
    currentCart = [];
    currentPayments = [];
    currentDiscount = 0;
    selectedCustomer = null;
    renderCart();
}

function updatePayButtonText() {
    const modeSelect = document.getElementById('posModeSelect');
    const payBtn = document.getElementById('btnPay');
    if (!payBtn) return;
    const mode = modeSelect ? modeSelect.value : 'direct';
    if (mode === 'order') {
        payBtn.innerHTML = '📋 Enviar a Cola';
    } else {
        payBtn.innerHTML = '💳 Cobrar';
    }
}

function setupModeListener() {
    const modeSelect = document.getElementById('posModeSelect');
    if (modeSelect) {
        modeSelect.addEventListener('change', function() {
            updatePayButtonText();
            updateBadges();
        });
    }
}

function updateBadges() {
    const taxSelect = document.getElementById('taxMode');
    if (taxSelect) {
        currentTaxMode = taxSelect.value;
    }
    const modeSelect = document.getElementById('posModeSelect');
    const modeText = modeSelect ? (modeSelect.value === 'order' ? 'Pedido en Cola' : 'Venta Directa') : 'Directa';
    document.getElementById('cartModeBadge').textContent = `Modo: ${modeText}`;
    const taxText = currentTaxMode === 'included' ? 'Incluido' : currentTaxMode === 'added' ? 'Agregado' : 'Exonerado';
    document.getElementById('cartTaxBadge').textContent = `IGV: ${taxText}`;
}

function renderCart() {
    const container = document.getElementById('cartItems');
    if (!container) return;

    updateBadges();

    if (currentCart.length === 0) {
        container.innerHTML = '<p class="empty-state">Carrito vacío</p>';
        document.getElementById('subtotal').textContent = 'S/ 0.00';
        document.getElementById('igv').textContent = 'S/ 0.00';
        document.getElementById('total').textContent = 'S/ 0.00';
        return;
    }

    let html = `<table style="width:100%; border-collapse:collapse; font-size:0.75rem;"><tbody>`;
    let subtotal = 0;
    currentCart.forEach((item, index) => {
        const total = item.quantity * item.price;
        subtotal += total;
        const price = parseFloat(item.price || 0).toFixed(2);
        const totalStr = total.toFixed(2);
        const priceTypeLabels = {'retail': 'Púb', 'wholesale': 'May', 'credit': 'Créd'};
        const label = priceTypeLabels[item.price_type] || 'Púb';
        
        const stockF = parseFloat(item.stock_official || 0).toFixed(2);
        const stockI = parseFloat(item.stock_internal || 0).toFixed(2);

        html += `
            <tr style="border-bottom:1px solid var(--border);">
                <td style="padding:0.5rem; text-align:left;">
                    <div>${item.product_name}</div>
                    <div style="font-size:0.65rem; color:var(--text-secondary);">${item.unit_name} (${label})</div>
                    <div style="font-size:0.65rem; color:var(--text-secondary);">Stock: ${stockF} (F) / ${stockI} (I)</div>
                </td>
                <td style="padding:0.5rem; text-align:center; font-size:0.75rem;">
                    <input type="number" min="1" value="${item.quantity}" style="width:40px; padding:0.1rem; border:1px solid var(--border); border-radius:var(--radius); text-align:center;" onchange="updateCartQuantity(${index}, parseFloat(this.value))">
                </td>
                <td style="padding:0.5rem; text-align:right; font-size:0.75rem;">
                    <input type="number" step="0.01" value="${price}" style="width:60px; padding:0.1rem; border:1px solid var(--border); border-radius:var(--radius); text-align:right;" onchange="updateCartPrice(${index}, parseFloat(this.value))">
                </td>
                <td style="padding:0.5rem; text-align:right; font-weight:bold; font-size:0.75rem;">S/ ${totalStr}</td>
                <td style="padding:0.5rem; text-align:center; font-size:0.75rem;">
                    <button class="btn btn-danger btn-sm" onclick="removeFromCart(${index})" style="padding:0.15rem 0.3rem; border:none; background:var(--danger); color:white; border-radius:var(--radius); cursor:pointer;">✕</button>
                </td>
            </tr>
        `;
    });
    html += `</tbody></table>`;
    container.innerHTML = html;

    const totals = calculateTotals(subtotal);
    document.getElementById('subtotal').textContent = 'S/ ' + totals.subtotal.toFixed(2);
    document.getElementById('igv').textContent = 'S/ ' + totals.igv.toFixed(2);
    document.getElementById('total').textContent = 'S/ ' + totals.total.toFixed(2);
}

function calculateTotals(subtotal) {
    let igv = 0, total = 0;
    switch(currentTaxMode) {
        case 'included':
            total = subtotal;
            igv = subtotal - (subtotal / 1.18);
            break;
        case 'added':
            igv = subtotal * 0.18;
            total = subtotal + igv;
            break;
        case 'exempt':
            igv = 0.00;
            total = subtotal;
            break;
    }
    if (currentDiscount > 0) total = total - (total * (currentDiscount / 100));
    return { subtotal, igv, total };
}

function toggleTaxMode(mode) { 
    currentTaxMode = mode; 
    renderCart(); 
    showNotification('Modo IGV cambiado', 'info'); 
}

function toggleSaleMode(mode) {
    renderCart();
}

document.addEventListener('change', function(e) {
    if (e.target.id === 'taxMode') toggleTaxMode(e.target.value);
    if (e.target.id === 'posModeSelect') toggleSaleMode(e.target.value);
    if (e.target.id === 'customerSelect') selectCustomer(e.target.value);
});

function selectCustomer(customerId) { selectedCustomer = customerId; }

function updatePaymentSummaryFromStatic() {
    const rows = document.querySelectorAll('#paymentMethodsList .payment-method-row');
    let totalPayed = 0;
    rows.forEach(row => {
        const amount = parseFloat(row.querySelector('.payment-amount').value);
        if (!isNaN(amount)) totalPayed += amount;
    });

    const total = parseFloat(document.getElementById('modalTotal').textContent.replace('S/ ', '').trim());
    const remaining = total - totalPayed;

    document.getElementById('totalPaidDisplay').textContent = `S/ ${totalPayed.toFixed(2)}`;
    document.getElementById('remainingDisplay').textContent = `S/ ${remaining.toFixed(2)}`;
    
    const remainingEl = document.getElementById('remainingDisplay');
    if (remaining > 0) {
        remainingEl.style.color = 'var(--primary)';
    } else if (remaining < 0) {
        remainingEl.style.color = 'var(--success)';
    } else {
        remainingEl.style.color = 'var(--text-secondary)';
    }
}

function setupPaymentModalListener() {
    const confirmBtn = document.getElementById('btnConfirmPay');
    if (confirmBtn) {
        confirmBtn.removeAttribute('onclick');
        confirmBtn.addEventListener('click', confirmPaymentFromModal);
    }

    document.querySelectorAll('#paymentMethodsList .payment-amount').forEach(input => {
        input.removeEventListener('input', updatePaymentSummaryFromStatic);
        input.addEventListener('input', updatePaymentSummaryFromStatic);
    });
}

function confirmPaymentFromModal() {
    const rows = document.querySelectorAll('#paymentMethodsList .payment-method-row');
    let newPayments = [];
    let totalAmount = 0;
    rows.forEach(row => {
        const method = row.querySelector('.payment-amount').dataset.method;
        const amount = parseFloat(row.querySelector('.payment-amount').value);
        const ref = row.querySelector('.payment-ref').value || null;
        if (amount > 0) {
            newPayments.push({ payment_method: method, amount: amount, reference_number: ref });
            totalAmount += amount;
        }
    });

    const totals = calculateTotals(currentCart.reduce((a, b) => a + b.quantity * b.price, 0));
    if (totalAmount < totals.total) {
        if (!confirm(`El monto total pagado (S/ ${totalAmount.toFixed(2)}) NO cubre el total de la venta (S/ ${totals.total.toFixed(2)}). ¿Desea continuar y registrar la deuda pendiente como crédito?`)) {
            return;
        }
    }

    currentPayments = newPayments;
    closeModal('paymentModal');
    processPayment();
}

function processPayment() {
    if (currentCart.length === 0) {
        showNotification('El carrito está vacío', 'error');
        return;
    }
    
    const modeSelect = document.getElementById('posModeSelect');
    const mode = modeSelect ? modeSelect.value : 'direct';

    if (mode === 'order') {
        createOrderInQueue();
        return;
    }

    const totals = calculateTotals(currentCart.reduce((a, b) => a + b.quantity * b.price, 0));
    const paid = currentPayments.reduce((a, b) => a + b.amount, 0);
    const remaining = totals.total - paid;

    if (remaining > 0.01 && currentPayments.length === 0) {
        openPaymentModal();
        return;
    }

    finalizeSale(totals);
}

function openPaymentModal() {
    const totals = calculateTotals(currentCart.reduce((a, b) => a + b.quantity * b.price, 0));
    document.getElementById('modalTotal').textContent = `S/ ${totals.total.toFixed(2)}`;
    
    document.querySelectorAll('#paymentMethodsList .payment-amount').forEach(input => input.value = '');
    document.querySelectorAll('#paymentMethodsList .payment-ref').forEach(input => input.value = '');
    
    updatePaymentSummaryFromStatic();
    document.getElementById('paymentModal').style.display = 'flex';
}

function finalizeSale(totals) {
    const token = getToken();
    if (!cashSessionId) { showNotification('Error: No hay sesión de caja activa.', 'error'); return; }
    
    const docType = document.getElementById('docType').value;
    const registerIdPadded = String(cashRegisterId || 1).padStart(3, '0');
    let prefix = '';
    
    if (docType === 'factura') prefix = 'F';
    else if (docType === 'boleta') prefix = 'B';
    else if (docType === 'nota_credito') prefix = 'NC';
    else if (docType === 'nota_debito') prefix = 'ND';
    else if (docType === 'ticket') prefix = 'T';
    else if (docType === 'nota_venta') prefix = 'NV';
    else if (docType === 'guia_remision') prefix = 'GR';
    else prefix = 'T';

    const series = prefix + registerIdPadded;

    if (!branchId || branchId === 0) {
        showNotification('Error: No se encontró una sucursal válida para el usuario.', 'error');
        return;
    }
    if (!selectedCustomer || selectedCustomer === '') {
        showNotification('Error: Debe seleccionar un cliente.', 'error');
        return;
    }

    const saleData = {
        customer_id: selectedCustomer,
        items: currentCart.map(item => ({
            product_id: item.product_id,
            unit_id: item.unit_id,
            quantity: item.quantity,
            price: parseFloat(item.price) || 0,
            discount: item.discount,
            conversion_factor_used: item.conversion_factor || 1
        })),
        payments: currentPayments,
        tax_mode: currentTaxMode,
        discount: currentDiscount,
        subtotal: totals.subtotal,
        igv: totals.igv,
        total: totals.total,
        document_type: docType,
        series: series,
        cash_session_id: cashSessionId,
        branch_id: branchId,
        warehouse_id: warehouseId
    };

    fetch(API_BASE + 'sales', {
        method: 'POST',
        headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' },
        body: JSON.stringify(saleData)
    })
    .then(res => res.json())
    .then(data => {
        if (data.success === true) {
            showNotification('Venta #' + data.data.number + ' completada', 'success');
            clearCart();
            renderPayments();
            askForPrint(data.data);
        } else {
            showNotification('Error: ' + data.message, 'error');
        }
    })
    .catch(err => {
        console.error('Error al guardar venta:', err);
        showNotification('Error de conexión al guardar venta.', 'error');
    });
}

function askForPrint(saleData) {
    const modal = document.getElementById('printModal');
    if (!modal) return;
    modal.style.display = 'flex';
    const printBtn = document.getElementById('btnPrintConfirm');
    const newPrintBtn = printBtn.cloneNode(true);
    printBtn.parentNode.replaceChild(newPrintBtn, printBtn);
    newPrintBtn.addEventListener('click', function() {
        const paperSize = document.querySelector('input[name="paperSize"]:checked').value;
        closeModal('printModal');
        printTicket(saleData, paperSize);
    });
}

// 🛡️ CORRECCIÓN ABSOLUTA: El sistema SOLO usará el diseño guardado en localStorage.
function printTicket(saleData, paperSize) {
    let layout = null;
    const savedLayout = localStorage.getItem('erp_tumi_ticket_layout');
    if (savedLayout) {
        try {
            const parsed = JSON.parse(savedLayout);
            if (parsed.layout_config && parsed.layout_config.length > 0) {
                layout = parsed.layout_config;
                if (parsed.paperSize) paperSize = parsed.paperSize;
            }
        } catch (e) { /* ignorar */ }
    }
    
    // 🛡️ FALLBACK SEGURO: Si no hay diseño guardado, se muestra un mensaje informativo.
    // NO se usan arrays hardcodeados que ignoren el Editor de Tickets.
    if (!layout) {
        const previewWindow = window.open('', '_blank', 'width=500,height=700');
        if (!previewWindow) {
            showNotification('🚫 El bloqueador de ventanas emergentes impidió abrir la previsualización.', 'error');
            return;
        }
        previewWindow.document.write(`
            <html><head><title>Error de diseño</title>
            <style>body { font-family: sans-serif; display: flex; justify-content: center; align-items: center; height: 100vh; }</style>
            </head><body>
            <div style="text-align: center; padding: 20px; border: 1px solid #ccc; background: #fff;">
                <h2 style="color: #d32f2f;">⚠️ Diseño de ticket no encontrado</h2>
                <p>No se ha guardado ningún diseño en el Editor de Tickets.</p>
                <p>Por favor, vaya a <strong>Editor de Tickets</strong>, diseñe su ticket y presione <strong>"💾 Guardar Plantilla"</strong>.</p>
            </div>
            </body></html>
        `);
        previewWindow.document.close();
        return;
    }

    const html = TicketRenderer.render(layout, saleData, paperSize);
    const previewWindow = window.open('', '_blank', 'width=500,height=700');

    if (!previewWindow) {
        showNotification('🚫 El bloqueador de ventanas emergentes impidió abrir la previsualización.', 'error');
        return;
    }

    previewWindow.document.write(`
        <html><head><title>Ticket de Venta</title>
        <style>
            body { margin:0; padding:0; background:#f5f5f5; display:flex; justify-content:center; align-items:center; min-height:100vh; }
            #ticket-wrapper { background:white; padding:20px; box-shadow:0 2px 10px rgba(0,0,0,0.1); }
        </style>
        </head><body>
        ${html}
        <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"><\/script>
        <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"><\/script>
        <script>
            const saleData = ${JSON.stringify(saleData)};
            TicketRenderer.initGraphics(saleData, 'ticket-wrapper');
        <\/script>
        </body></html>
    `);
    previewWindow.document.close();

    setTimeout(() => {
        previewWindow.focus();
        previewWindow.print();
    }, 1000);
}

function createOrderInQueue() {
    const token = getToken();
    const tableNumber = document.getElementById('order-table-number')?.value || null;
    const orderNotes = document.getElementById('order-notes')?.value || null;
    const orderType = document.getElementById('order-type')?.value || 'dine_in';
    const orderData = {
        customer_id: selectedCustomer,
        items: currentCart.map(item => ({ product_id: item.product_id, quantity: item.quantity, unit_price: parseFloat(item.price) || 0, notes: null })),
        table_number: tableNumber, notes: orderNotes, order_type: orderType, branch_id: branchId
    };
    fetch(API_BASE + 'orders', { method: 'POST', headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' }, body: JSON.stringify(orderData) })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showNotification('✅ Pedido #' + data.data.id + ' enviado a la cola', 'success');
            clearCart();
            renderPayments();
        } else {
            showNotification('❌ Error: ' + data.message, 'error');
        }
    });
}

function renderPayments() {
    const container = document.getElementById('payment-list');
    if (!container) return;
    container.innerHTML = '';
    currentPayments.forEach((p, idx) => {
        const div = document.createElement('div');
        div.className = 'payment-item';
        div.innerHTML = `<span>${p.method.toUpperCase()}: S/ ${p.amount.toFixed(2)}</span><button onclick="removePayment(${idx})" class="btn btn-danger btn-sm">✕</button>`;
        container.appendChild(div);
    });
}

function removePayment(index) { currentPayments.splice(index, 1); renderCart(); renderPayments(); }

function showNotification(message, type = 'info') {
    if (typeof UI !== 'undefined' && UI.notify) UI.notify(message, type);
    else alert(message);
}

function attachGlobalListeners() {
    const searchInput = document.getElementById('product-search');
    if (searchInput) {
        searchInput.addEventListener('input', function(e) {
            const query = this.value.trim();
            searchProducts(query);
        });
    }
}

function setupGlobalKeyListeners() {
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeEquivModal();
            closeModal('paymentModal');
            closeModal('printModal');
        }
    });
}

window.selectProduct = selectProduct;
window.addToCart = addToCart;
window.addToCartById = addToCartById;
window.removeFromCart = removeFromCart;
window.updateCartQuantity = updateCartQuantity;
window.updateCartPrice = updateCartPrice;
window.applyDiscount = applyDiscount;
window.clearCart = clearCart;
window.switchView = switchView;
window.searchProducts = searchProducts;
window.toggleTaxMode = toggleTaxMode;
window.selectCustomer = selectCustomer;
window.processPayment = processPayment;
window.openPaymentModal = openPaymentModal;
window.confirmPaymentFromModal = confirmPaymentFromModal;
window.updatePaymentSummaryFromStatic = updatePaymentSummaryFromStatic;
window.renderPayments = renderPayments;
window.showEquivalencySelector = showEquivalencySelector;
window.closeEquivModal = closeEquivModal;
window.closeModal = closeModal;

function closeEquivModal() { const modal = document.getElementById('equiv-modal'); if (modal) modal.style.display = 'none'; }
function closeModal(id) { const modal = document.getElementById(id); if (modal) modal.style.display = 'none'; }