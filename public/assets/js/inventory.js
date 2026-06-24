/**
 * Inventory Module - Gestión de Inventario Profesional en Vista Lista
 */
let inventoryData = [];
let warehouses = [];

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await loadWarehouses();
    setupEventListeners();
});

async function loadWarehouses() {
    try {
        const response = await API.get('api/warehouses');
        if (response.success) {
            warehouses = response.data || [];
            const select = document.getElementById('warehouseFilter');
            select.innerHTML = '<option value="">Seleccionar Almacén...</option>' +
                warehouses.map(w => `<option value="${w.id}">${w.name}</option>`).join('');
        }
    } catch (error) { console.error('Error cargando almacenes:', error); }
}

function setupEventListeners() {
    document.getElementById('warehouseFilter').addEventListener('change', loadInventory);
    document.getElementById('searchInput').addEventListener('input', filterInventory);
    document.getElementById('btnAdjustInventory').addEventListener('click', openAdjustModal);
    document.getElementById('btnConfirmAdjust').addEventListener('click', confirmAdjust);
}

async function loadInventory() {
    const warehouseId = document.getElementById('warehouseFilter').value;
    if (!warehouseId) {
        document.getElementById('inventoryTableBody').innerHTML = '<tr><td colspan="9" class="empty-state">Selecciona un almacén para cargar el inventario.</td></tr>';
        return;
    }
    try {
        const response = await API.get(`api/inventory?warehouse_id=${warehouseId}`);
        if (response.success) {
            inventoryData = response.data || [];
            renderInventory(inventoryData);
        }
    } catch (error) { console.error('Error cargando inventario:', error); }
}

function renderInventory(list) {
    const tbody = document.getElementById('inventoryTableBody');
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" class="empty-state">No hay productos en este almacén.</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(item => `
        <tr>
            <td>${item.id}</td>
            <td><strong>${item.sku || '-'}</strong></td>
            <td>${item.name}</td>
            <td>${item.unit_name || '-'}</td>
            <td style="color:var(--success); font-weight:bold;">${parseFloat(item.stock_official || 0).toFixed(2)}</td>
            <td style="color:var(--info); font-weight:bold;">${parseFloat(item.stock_internal || 0).toFixed(2)}</td>
            <td>S/ ${parseFloat(item.fiscal_value || 0).toFixed(2)}</td>
            <td><span class="badge badge-success">OK</span></td>
            <td><button class="btn-icon" onclick="openAdjustModal(${item.id})" title="Ajustar">✏️</button></td>
        </tr>
    `).join('');
}

function filterInventory() {
    const search = document.getElementById('searchInput').value.toLowerCase().trim();
    if (!search) { renderInventory(inventoryData); return; }
    const filtered = inventoryData.filter(item => 
        item.name.toLowerCase().includes(search) || 
        (item.sku && item.sku.toLowerCase().includes(search))
    );
    renderInventory(filtered);
}

async function openAdjustModal(productId = null) {
    document.getElementById('adjustModal').style.display = 'flex';
    const select = document.getElementById('adjustProduct');
    select.innerHTML = '<option value="">Seleccionar producto...</option>' +
        inventoryData.map(p => `<option value="${p.id}" ${p.id == productId ? 'selected' : ''}>${p.name}</option>`).join('');
    if (productId) {
        const product = inventoryData.find(p => p.id == productId);
        if (product) {
            document.getElementById('adjustOfficial').value = product.stock_official;
            document.getElementById('adjustInternal').value = product.stock_internal;
        }
    } else {
        document.getElementById('adjustOfficial').value = '';
        document.getElementById('adjustInternal').value = '';
        document.getElementById('adjustReason').value = '';
    }
}

async function confirmAdjust() {
    const productId = document.getElementById('adjustProduct').value;
    const official = parseFloat(document.getElementById('adjustOfficial').value);
    const internal = parseFloat(document.getElementById('adjustInternal').value);
    const reason = document.getElementById('adjustReason').value;
    const warehouseId = document.getElementById('warehouseFilter').value;

    if (!productId || isNaN(official) || isNaN(internal) || !reason) {
        UI.notify('Complete todos los campos.', 'warning');
        return;
    }

    try {
        const response = await API.post('api/inventory/adjust', {
            product_id: parseInt(productId),
            warehouse_id: parseInt(warehouseId),
            new_stock_official: official,
            new_stock_internal: internal,
            reason: reason
        });
        if (response.success) {
            UI.notify('✅ Stock ajustado correctamente', 'success');
            closeModal('adjustModal');
            loadInventory();
        }
    } catch (error) {}
}

function closeModal(id) { document.getElementById(id).style.display = 'none'; }