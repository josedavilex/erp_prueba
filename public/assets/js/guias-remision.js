/**
 * Guias Remision Module - CRUD con buscador y equivalencias
 */
let guias = [];
let productsForGuia = [];
let equivalenciesForGuia = {};

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await loadGuias();
    setupEventListeners();
});

async function loadGuias() {
    try {
        const response = await API.get('api/guias-remision');
        if (response.success) {
            guias = response.data || [];
            renderGuias(guias);
        }
    } catch (error) { console.error('Error cargando guías:', error); }
}

function renderGuias(list) {
    const tbody = document.getElementById('guiasTableBody');
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty-state">No hay guías de remisión</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(g => `
        <tr>
            <td>${g.id}</td>
            <td><strong>GR-${String(g.id).padStart(6, '0')}</strong></td>
            <td>${g.origin_warehouse_name || g.origin_warehouse_id || '-'}</td>
            <td>${g.dest_warehouse_name || g.dest_warehouse_id || '-'}</td>
            <td>${g.transportista || '-'}</td>
            <td>${new Date(g.created_at).toLocaleDateString('es-PE')}</td>
            <td><span class="badge ${g.status === 'emitido' ? 'badge-success' : 'badge-danger'}">${g.status === 'emitido' ? 'Emitido' : 'Cancelado'}</span></td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon" onclick="viewGuia(${g.id})" title="Ver">👁️</button>
                    <button class="btn-icon danger" onclick="deleteGuia(${g.id})" title="Eliminar">🗑️</button>
                </div>
            </td>
        </tr>
    `).join('');
}

function setupEventListeners() {
    document.getElementById('btnNewGuia').addEventListener('click', openGuiaModal);
    document.getElementById('btnSaveGuia').addEventListener('click', saveGuia);
    document.getElementById('searchInput').addEventListener('input', filterGuias);
}

function filterGuias() {
    const query = document.getElementById('searchInput').value.toLowerCase();
    const filtered = guias.filter(g => 
        String(g.id).includes(query) || 
        (g.origin_warehouse_name && g.origin_warehouse_name.toLowerCase().includes(query)) ||
        (g.transportista && g.transportista.toLowerCase().includes(query))
    );
    renderGuias(filtered);
}

async function openGuiaModal() {
    document.getElementById('guiaModalTitle').textContent = 'Nueva Guía de Remisión';
    document.getElementById('guiaModal').style.display = 'flex';
    
    // Cargar almacenes
    API.get('api/warehouses').then(res => {
        if (res.success) {
            const options = '<option value="">Seleccionar...</option>' + res.data.map(w => `<option value="${w.id}">${w.name}</option>`).join('');
            document.getElementById('guiaOrigin').innerHTML = options;
            document.getElementById('guiaDest').innerHTML = options;
        }
    });

    // Cargar productos para el selector
    const prodRes = await API.get('api/products');
    if (prodRes.success) {
        productsForGuia = prodRes.data || [];
        const ids = productsForGuia.map(p => p.id).join(',');
        if (ids) {
            const equivRes = await API.get(`api/products/equivalencies?ids=${ids}`);
            if (equivRes.success) {
                equivRes.data.forEach(item => {
                    const productId = item.product_id;
                    if (!equivalenciesForGuia[productId]) {
                        equivalenciesForGuia[productId] = [];
                    }
                    item.equivalencies.forEach(eq => {
                        equivalenciesForGuia[productId].push(eq);
                    });
                });
            }
        }
    }

    document.getElementById('guiaItemsContainer').innerHTML = '';
    addGuiaItemRow();
}

function addGuiaItemRow(item = null) {
    const container = document.getElementById('guiaItemsContainer');
    const row = document.createElement('div');
    row.className = 'guia-item-row';
    row.style.cssText = 'display:flex; flex-direction:column; gap:0.25rem; margin-bottom:1rem; border-bottom:1px solid var(--border); padding-bottom:10px;';
    
    row.innerHTML = `
        <div style="display:flex; gap:0.5rem; align-items:center;">
            <input type="text" class="itemProductSearch" placeholder="🔍 Buscar producto..." style="flex:2; padding:0.25rem; border:1px solid var(--border); border-radius:4px;">
            <select class="itemProduct" style="flex:2; padding:0.25rem; border:1px solid var(--border); border-radius:4px;"><option value="">Seleccionar...</option></select>
        </div>
        <div style="display:flex; gap:0.5rem; align-items:center;">
            <input type="number" class="itemQty" placeholder="Cant." step="0.01" style="flex:1; padding:0.25rem; border:1px solid var(--border); border-radius:4px;">
            <select class="itemUnit" style="flex:1; padding:0.25rem; border:1px solid var(--border); border-radius:4px;"><option value="">Unidad...</option></select>
            <button class="btn-icon danger" onclick="this.closest('.guia-item-row').remove()" style="padding:0.25rem 0.5rem;">✕</button>
        </div>
    `;
    container.appendChild(row);
    setupGuiaItemRow(row);
}

function setupGuiaItemRow(row) {
    const searchInput = row.querySelector('.itemProductSearch');
    const productSelect = row.querySelector('.itemProduct');
    const unitSelect = row.querySelector('.itemUnit');

    // Poblar productos
    const productsHTML = '<option value="">Seleccionar...</option>' + productsForGuia.map(p => `<option value="${p.id}">${p.name} (${p.sku})</option>`).join('');
    productSelect.innerHTML = productsHTML;

    // Búsqueda en tiempo real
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

    // Al seleccionar producto, cargar equivalencias
    productSelect.addEventListener('change', function() {
        const productId = parseInt(this.value);
        const product = productsForGuia.find(p => p.id === productId);
        unitSelect.innerHTML = '<option value="">Unidad...</option>';
        if (!product) return;

        const baseOpt = document.createElement('option');
        baseOpt.value = product.base_unit_id;
        baseOpt.textContent = product.unit_name || 'Unidad Base';
        unitSelect.appendChild(baseOpt);

        const eqs = equivalenciesForGuia[productId] || [];
        eqs.forEach(eq => {
            const opt = document.createElement('option');
            opt.value = eq.alternative_unit_id;
            opt.textContent = `${eq.unit_name} (Factor: ${eq.conversion_factor})`;
            unitSelect.appendChild(opt);
        });
    });
}

async function saveGuia() {
    const items = [];
    document.querySelectorAll('#guiaItemsContainer .guia-item-row').forEach(row => {
        const productId = row.querySelector('.itemProduct').value;
        const unitId = row.querySelector('.itemUnit').value;
        const qty = parseFloat(row.querySelector('.itemQty').value);
        if (productId && unitId && qty > 0) {
            items.push({ 
                product_id: parseInt(productId), 
                unit_id: parseInt(unitId), 
                quantity: qty 
            });
        }
    });

    if (items.length === 0) {
        UI.notify('Agrega al menos un item con cantidad válida.', 'warning');
        return;
    }

    const data = {
        origin_warehouse_id: document.getElementById('guiaOrigin').value,
        dest_warehouse_id: document.getElementById('guiaDest').value,
        transportista: document.getElementById('guiaTransportista').value,
        vehiculo: document.getElementById('guiaVehiculo').value,
        conductor: document.getElementById('guiaConductor').value,
        tipo_traslado: 'transferencia',
        items: items
    };

    try {
        const response = await API.post('api/guias-remision', data);
        if (response.success) {
            UI.notify('✅ Guía creada exitosamente.', 'success');
            closeModal('guiaModal');
            await loadGuias();
        }
    } catch (error) {}
}

function viewGuia(id) { 
    const guia = guias.find(g => g.id === id);
    if (guia) {
        alert(`📦 Guía GR-${String(id).padStart(6, '0')}\n\nOrigen: ${guia.origin_warehouse_name || guia.origin_warehouse_id}\nDestino: ${guia.dest_warehouse_name || guia.dest_warehouse_id}\nTransportista: ${guia.transportista || 'N/A'}`);
    }
}

async function deleteGuia(id) {
    if (!confirm('¿Eliminar esta guía?')) return;
    try {
        const response = await API.delete(`api/guias-remision/${id}`);
        if (response.success) await loadGuias();
    } catch (error) {}
}

function closeModal(id) { document.getElementById(id).style.display = 'none'; }