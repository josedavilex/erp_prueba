/**
 * Purchases Module - Gestión de Compras con buscador, equivalencias, sucursal y kardex
 */
let purchases = [];
let suppliers = [];
let branches = [];
let warehouses = [];
let products = [];
let equivalenciesCache = {};
let currentUser = null;

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    currentUser = Auth.getUser();
    await Promise.all([loadPurchases(), loadFormOptions(), loadCompanyInfo()]);
    setupEventListeners();
    setupKardexListener();
});

async function loadPurchases() {
    try {
        const response = await API.get('api/purchases');
        if (response.success) {
            purchases = response.data || [];
            renderPurchases(purchases);
        }
    } catch (error) { console.error('Error cargando compras:', error); }
}

async function loadFormOptions() {
    try {
        const [supRes, branchRes, whRes, prodRes] = await Promise.all([
            API.get('api/providers'),
            API.get('api/branches'),
            API.get('api/warehouses'),
            API.get('api/products')
        ]);
        if (supRes.success) suppliers = supRes.data || [];
        if (branchRes.success) branches = branchRes.data || [];
        if (whRes.success) warehouses = whRes.data || [];
        if (prodRes.success) {
            products = prodRes.data || [];
            await loadEquivalenciesForProducts(products);
        }
        populatePurchaseSelects();
    } catch (error) { console.error('Error cargando opciones:', error); }
}

async function loadCompanyInfo() {
    if (!currentUser) return;
    try {
        const companyRes = await API.get(`api/companies/${currentUser.company_id}`);
        if (companyRes.success) {
            document.getElementById('purchaseCompanyDisplay').textContent = companyRes.data.business_name || 'Empresa ' + currentUser.company_id;
        } else {
            document.getElementById('purchaseCompanyDisplay').textContent = 'Empresa ' + currentUser.company_id;
        }
    } catch (e) {
        document.getElementById('purchaseCompanyDisplay').textContent = 'Empresa ' + currentUser.company_id;
    }
}

async function loadEquivalenciesForProducts(productList) {
    if (!productList.length) return;
    const ids = productList.map(p => p.id).join(',');
    try {
        const response = await API.get(`api/products/equivalencies?ids=${ids}`);
        if (response.success) {
            response.data.forEach(item => {
                const productId = item.product_id;
                if (!equivalenciesCache[productId]) {
                    equivalenciesCache[productId] = [];
                }
                item.equivalencies.forEach(eq => {
                    equivalenciesCache[productId].push(eq);
                });
            });
        }
    } catch (error) {
        console.warn('No se pudieron cargar equivalencias para compras:', error);
    }
}

function populatePurchaseSelects() {
    document.getElementById('purchaseSupplier').innerHTML = '<option value="">Seleccionar...</option>' + suppliers.map(s => `<option value="${s.id}">${s.name}</option>`).join('');
    document.getElementById('purchaseBranch').innerHTML = '<option value="">Seleccionar...</option>' + branches.map(b => `<option value="${b.id}">${b.name}</option>`).join('');
    document.getElementById('purchaseWarehouse').innerHTML = '<option value="">Seleccionar...</option>' + warehouses.map(w => `<option value="${w.id}">${w.name}</option>`).join('');

    setupRowEventListeners(document.getElementById('purchaseItemsContainer').firstElementChild);
}

function setupRowEventListeners(row) {
    const searchInput = row.querySelector('.itemProductSearch');
    const productSelect = row.querySelector('.itemProduct');
    const unitSelect = row.querySelector('.itemUnit');

    const productsHTML = '<option value="">Seleccionar...</option>' + products.map(p => `<option value="${p.id}">${p.name} (${p.sku})</option>`).join('');
    productSelect.innerHTML = productsHTML;

    searchInput.addEventListener('input', function() {
        const query = this.value.toLowerCase().trim();
        Array.from(productSelect.options).forEach(option => {
            const text = option.textContent.toLowerCase();
            if (!query || text.includes(query)) {
                option.style.display = '';
            } else {
                option.style.display = 'none';
            }
        });
        if (productSelect.selectedOptions.length > 0 && productSelect.selectedOptions[0].style.display === 'none') {
            productSelect.value = '';
            productSelect.dispatchEvent(new Event('change'));
        }
    });

    productSelect.addEventListener('change', function() {
        const productId = parseInt(this.value);
        updateUnitOptions(productId, unitSelect);
    });

    row.querySelector('.itemQty').addEventListener('input', updatePurchaseTotals);
    row.querySelector('.itemCost').addEventListener('input', updatePurchaseTotals);
}

function updateUnitOptions(productId, unitSelect) {
    const product = products.find(p => p.id === productId);
    unitSelect.innerHTML = '<option value="">Unidad...</option>';
    if (!product) return;

    const baseOpt = document.createElement('option');
    baseOpt.value = product.base_unit_id;
    baseOpt.textContent = product.unit_name || 'Unidad Base';
    baseOpt.dataset.factor = 1;
    unitSelect.appendChild(baseOpt);

    const eqs = equivalenciesCache[productId] || [];
    eqs.forEach(eq => {
        const opt = document.createElement('option');
        opt.value = eq.alternative_unit_id;
        opt.textContent = `${eq.unit_name} (Factor: ${eq.conversion_factor})`;
        opt.dataset.factor = eq.conversion_factor;
        unitSelect.appendChild(opt);
    });
}

function renderPurchases(list) {
    const tbody = document.getElementById('purchasesTableBody');
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" class="empty-state">No se encontraron compras</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(p => `
        <tr>
            <td>${p.id}</td>
            <td><strong>${p.document_type.toUpperCase()} ${p.document_number}</strong></td>
            <td>${p.provider_name || p.supplier_id || '-'}</td>
            <td>${p.warehouse_id || '-'}</td>
            <td>S/ ${parseFloat(p.subtotal || 0).toFixed(2)}</td>
            <td>S/ ${parseFloat(p.igv || 0).toFixed(2)}</td>
            <td class="value-cell">S/ ${parseFloat(p.total || 0).toFixed(2)}</td>
            <td><span class="badge ${p.status === 'completed' ? 'badge-success' : p.status === 'voided' ? 'badge-danger' : 'badge-warning'}">${p.status || 'Pendiente'}</span></td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon" onclick="viewPurchase(${p.id})" title="Ver">👁️</button>
                    ${p.status === 'completed' ? `<button class="btn-icon danger" onclick="voidPurchase(${p.id})" title="Anular">🚫</button>` : ''}
                </div>
            </td>
        </tr>
    `).join('');
}

function setupEventListeners() {
    document.getElementById('btnNewPurchase').addEventListener('click', () => openPurchaseModal());
    document.getElementById('btnSavePurchase').addEventListener('click', savePurchase);
    document.getElementById('searchInput').addEventListener('input', filterPurchases);
    document.getElementById('docTypeFilter').addEventListener('change', filterPurchases);
    document.getElementById('purchaseTaxMode').addEventListener('change', updatePurchaseTotals);
}

function setupKardexListener() {
    document.getElementById('purchaseDocType').addEventListener('change', function() {
        const docType = this.value;
        const indicator = document.getElementById('kardexIndicator');
        if (['factura', 'boleta'].includes(docType)) {
            indicator.textContent = 'Kardex Fiscal y Kardex Interno';
            indicator.className = 'badge badge-success';
        } else {
            indicator.textContent = 'Kardex Interno (No afecta Fiscal)';
            indicator.className = 'badge badge-warning';
        }
    });
}

function filterPurchases() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const docType = document.getElementById('docTypeFilter').value;
    const filtered = purchases.filter(p => 
        (p.document_number.toLowerCase().includes(search) || (p.provider_name && p.provider_name.toLowerCase().includes(search))) &&
        (!docType || p.document_type === docType)
    );
    renderPurchases(filtered);
}

function openPurchaseModal() {
    document.getElementById('modalTitle').textContent = 'Nueva Compra';
    document.getElementById('purchaseId').value = '';
    document.getElementById('purchaseDocNumber').value = '';
    document.getElementById('purchaseSubtotal').textContent = 'S/ 0.00';
    document.getElementById('purchaseIgv').textContent = 'S/ 0.00';
    document.getElementById('purchaseTotal').textContent = 'S/ 0.00';
    document.getElementById('purchaseTaxMode').value = 'exempt';
    
    const container = document.getElementById('purchaseItemsContainer');
    container.innerHTML = `
        <div class="purchase-item-row" style="display:flex; flex-direction:column; gap:0.25rem; margin-bottom:1rem; border-bottom:1px solid var(--border); padding-bottom:10px;">
            <div style="display:flex; gap:0.5rem; width:100%; align-items:center;">
                <input type="text" class="itemProductSearch" placeholder="🔍 Buscar producto..." style="flex:1.5; padding:0.25rem; border:1px solid var(--border); border-radius:4px;">
                <select class="itemProduct" required style="flex:2; padding:0.25rem; border:1px solid var(--border); border-radius:4px;"><option value="">Seleccionar...</option></select>
                <select class="itemUnit" required style="flex:1; padding:0.25rem; border:1px solid var(--border); border-radius:4px;"><option value="">Unidad...</option></select>
            </div>
            <div style="display:flex; gap:0.5rem; width:100%; align-items:center; margin-top:0.25rem;">
                <input type="number" class="itemQty" placeholder="Cant." step="0.01" style="flex:1; padding:0.25rem; border:1px solid var(--border); border-radius:4px;" required>
                <input type="number" class="itemCost" placeholder="Costo Unit." step="0.01" style="flex:1; padding:0.25rem; border:1px solid var(--border); border-radius:4px;" required>
                <button type="button" class="btn-icon" onclick="addPurchaseItemRow()" style="background:var(--success);color:white; padding:0.25rem 0.5rem; border:none; border-radius:4px; cursor:pointer;">➕</button>
            </div>
        </div>
    `;
    const event = new Event('change');
    document.getElementById('purchaseDocType').dispatchEvent(event);
    
    setupRowEventListeners(container.firstElementChild);
    document.getElementById('purchaseModal').style.display = 'flex';
}

function addPurchaseItemRow() {
    const container = document.getElementById('purchaseItemsContainer');
    const lastRow = container.lastElementChild;
    const newRow = lastRow.cloneNode(true);
    
    newRow.querySelector('.itemProductSearch').value = '';
    newRow.querySelector('.itemProduct').value = '';
    newRow.querySelector('.itemUnit').innerHTML = '<option value="">Unidad...</option>';
    newRow.querySelector('.itemQty').value = '';
    newRow.querySelector('.itemCost').value = '';
    
    const btn = newRow.querySelector('.btn-icon');
    btn.textContent = '❌';
    btn.style.background = 'var(--danger)';
    btn.onclick = function() { 
        this.closest('.purchase-item-row').remove(); 
        updatePurchaseTotals(); 
    };
    
    container.appendChild(newRow);
    setupRowEventListeners(newRow);
    updatePurchaseTotals();
}

function updatePurchaseTotals() {
    let subtotal = 0;
    document.querySelectorAll('#purchaseItemsContainer .purchase-item-row').forEach(row => {
        const qty = parseFloat(row.querySelector('.itemQty').value) || 0;
        const cost = parseFloat(row.querySelector('.itemCost').value) || 0;
        subtotal += qty * cost;
    });
    const taxMode = document.getElementById('purchaseTaxMode').value;
    let igv = 0;
    let total = subtotal;
    if (taxMode === 'added') {
        igv = subtotal * 0.18;
        total = subtotal + igv;
    } else if (taxMode === 'included') {
        total = subtotal;
        igv = total - (total / 1.18);
        subtotal = total - igv;
    } else {
        igv = 0;
        total = subtotal;
    }
    document.getElementById('purchaseSubtotal').textContent = `S/ ${subtotal.toFixed(2)}`;
    document.getElementById('purchaseIgv').textContent = `S/ ${igv.toFixed(2)}`;
    document.getElementById('purchaseTotal').textContent = `S/ ${total.toFixed(2)}`;
}

async function savePurchase() {
    const supplierId = document.getElementById('purchaseSupplier').value;
    const branchId = document.getElementById('purchaseBranch').value;
    const warehouseId = document.getElementById('purchaseWarehouse').value;
    const docType = document.getElementById('purchaseDocType').value;
    const docNumber = document.getElementById('purchaseDocNumber').value;
    const taxMode = document.getElementById('purchaseTaxMode').value;
    const items = [];
    
    document.querySelectorAll('#purchaseItemsContainer .purchase-item-row').forEach(row => {
        const productId = row.querySelector('.itemProduct').value;
        const unitSelect = row.querySelector('.itemUnit');
        const unitId = unitSelect.value;
        const factor = unitSelect.selectedOptions[0]?.dataset?.factor || 1;
        const qty = parseFloat(row.querySelector('.itemQty').value);
        const cost = parseFloat(row.querySelector('.itemCost').value);
        if (productId && unitId && qty > 0 && cost > 0) {
            items.push({
                product_id: parseInt(productId),
                unit_measure_id: parseInt(unitId),
                conversion_factor_used: parseFloat(factor),
                quantity: qty,
                unit_cost: cost,
                subtotal: qty * cost
            });
        }
    });
    
    let subtotal = items.reduce((s, i) => s + i.subtotal, 0);
    let igv = 0;
    let total = subtotal;
    if (taxMode === 'added') {
        igv = subtotal * 0.18;
        total = subtotal + igv;
    } else if (taxMode === 'included') {
        total = subtotal;
        igv = total - (total / 1.18);
    } else {
        igv = 0;
        total = subtotal;
    }

    if (!supplierId || !branchId || !warehouseId || items.length === 0 || !docNumber) {
        UI.notify('Complete todos los campos obligatorios y agregue al menos un ítem.', 'warning');
        return;
    }
    
    const data = {
        supplier_id: parseInt(supplierId),
        branch_id: parseInt(branchId),
        warehouse_id: parseInt(warehouseId),
        document_type: docType,
        document_number: docNumber,
        subtotal: subtotal,
        igv: igv,
        total: total,
        is_exonerated: taxMode === 'exempt' ? 1 : 0,
        tax_mode: taxMode,
        items: items
    };
    
    try {
        const response = await API.post('api/purchases', data);
        if (response.success) {
            closeModal('purchaseModal');
            await loadPurchases();
        }
    } catch (error) {}
}

async function viewPurchase(id) {
    try {
        const response = await API.get(`api/purchases/${id}`);
        if (response.success) {
            const p = response.data;
            alert(`Compra #${p.document_type.toUpperCase()} ${p.document_number}\nProveedor: ${p.supplier_id || '-'}\nTotal: S/ ${p.total}`);
        }
    } catch (error) { console.error(error); }
}

async function voidPurchase(id) {
    if (!confirm('¿Estás seguro de anular esta compra? Se revertirá el stock.')) return;
    try {
        const response = await API.post(`api/purchases/${id}/void`);
        if (response.success) {
            UI.notify('Compra anulada y stock revertido.', 'success');
            await loadPurchases();
        }
    } catch (error) {}
}

function closeModal(id) { document.getElementById(id).style.display = 'none'; }