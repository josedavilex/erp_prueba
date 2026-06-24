/**
 * Sales Module - Gestión de Ventas Facturadas y Pedidos en Cola
 */
let sales = [];
let currentSaleData = null;
let orders = [];
let productsForEdit = [];
let equivalenciesForEdit = {};
let currentOrderToPay = null;

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('dateFrom').value = today;
    document.getElementById('dateTo').value = today;
    
    await loadSales();
    setupEventListeners();
    setupEditOrderListeners();
    setupOrderPaymentListeners();
});

async function loadSales(filters = {}) {
    try {
        let url = 'api/sales';
        const params = new URLSearchParams();
        if (filters.dateFrom) params.append('start_date', filters.dateFrom);
        if (filters.dateTo) params.append('end_date', filters.dateTo);
        if (filters.docType) params.append('document_type', filters.docType);
        if (filters.status) params.append('status', filters.status);
        if (params.toString()) url += '?' + params.toString();

        const response = await API.get(url);
        if (response.success) {
            sales = response.data || [];
            renderSales(sales);
            updateSummary(sales);
        }
    } catch (error) {
        console.error('Error cargando ventas:', error);
        const tbody = document.getElementById('salesTableBody');
        tbody.innerHTML = `<tr><td colspan="8" class="empty-state" style="color:var(--danger);font-weight:bold;">❌ Error al cargar: ${error.message}</td></tr>`;
        document.getElementById('totalSales').textContent = 'S/ 0.00';
        document.getElementById('totalQty').textContent = '0';
        document.getElementById('avgTicket').textContent = 'S/ 0.00';
    }
}

function renderSales(list) {
    const tbody = document.getElementById('salesTableBody');
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty-state">No se encontraron ventas</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(s => {
        const statusClass = s.status === 'completed' ? 'badge-success' : 
                           s.status === 'cancelled' ? 'badge-danger' : 'badge-warning';
        const statusText = s.status === 'completed' ? 'Completada' : 
                          s.status === 'cancelled' ? 'Cancelada' : 'Anulada';
        return `
            <tr>
                <td>${s.id}</td>
                <td><strong>${s.series}-${String(s.number).padStart(8, '0')}</strong></td>
                <td>${s.customer_name || '-'}</td>
                <td><span class="doc-badge doc-${s.document_type}">${s.document_type}</span></td>
                <td class="value-cell">S/ ${parseFloat(s.total_amount || 0).toFixed(2)}</td>
                <td><span class="badge ${statusClass}">${statusText}</span></td>
                <td>${new Date(s.created_at).toLocaleDateString('es-PE')}</td>
                <td>
                    <div class="action-btns">
                        <button class="btn-icon" onclick="viewTicket(${s.id})" title="Ver Detalle y Reimprimir">👁️</button>
                        ${s.status === 'completed' ? `<button class="btn-icon danger" onclick="voidSale(${s.id})" title="Anular">🚫</button>` : ''}
                    </div>
                </td>
            </tr>
        `;
    }).join('');
}

function updateSummary(list) {
    const completed = list.filter(s => s.status === 'completed');
    const total = completed.reduce((sum, s) => sum + parseFloat(s.total_amount || 0), 0);
    const avg = completed.length > 0 ? total / completed.length : 0;
    
    document.getElementById('totalSales').textContent = `S/ ${total.toFixed(2)}`;
    document.getElementById('totalQty').textContent = completed.length;
    document.getElementById('avgTicket').textContent = `S/ ${avg.toFixed(2)}`;
}

function setupEventListeners() {
    document.getElementById('btnApplySalesFilters').addEventListener('click', applyFilters);
    document.querySelectorAll('#dateFrom, #dateTo').forEach(el => {
        el.addEventListener('change', applyFilters);
    });
}

function applyFilters() {
    const dateFrom = document.getElementById('dateFrom').value;
    const dateTo = document.getElementById('dateTo').value;
    const docType = document.getElementById('docTypeFilter').value;
    const status = document.getElementById('statusFilter').value;
    loadSales({ dateFrom, dateTo, docType, status });
}

async function viewTicket(id) {
    const modal = document.getElementById('saleDetailModal');
    const content = document.getElementById('saleDetailContent');
    const title = document.getElementById('saleDetailTitle');
    content.innerHTML = '<div style="text-align: center; padding: 2rem;">Cargando detalle...</div>';
    modal.style.display = 'flex';
    
    try {
        const response = await API.get(`api/sales/${id}`);
        if (response.success && response.data) {
            currentSaleData = response.data;
            const s = currentSaleData;
            title.textContent = `Detalle de Venta: ${s.series}-${String(s.number).padStart(8, '0')}`;
            
            // 🛡️ Cargar layout del ticket para visualización
            let layout = null;
            let paperSize = '80mm';
            const savedLayout = localStorage.getItem('erp_tumi_ticket_layout');
            if (savedLayout) {
                try {
                    const parsed = JSON.parse(savedLayout);
                    if (parsed.layout_config && parsed.layout_config.length > 0) layout = parsed.layout_config;
                    if (parsed.paperSize) paperSize = parsed.paperSize;
                } catch (e) {}
            }
            if (!layout) {
                layout = [
                    { type: 'header', config: { content: 'ERP TUMI', align: 'center', fontSize: 16, bold: 1 } },
                    { type: 'table_header', config: { content: '', align: 'center', fontSize: 12, bold: 1 } },
                    { type: 'item_row', config: { content: '', align: 'center', fontSize: 10, bold: 0 } },
                    { type: 'total_row', config: { content: '', align: 'center', fontSize: 12, bold: 1 } }
                ];
            }

            let ticketHtml = TicketRenderer.render(layout, s, paperSize);
            content.innerHTML = `<div id="ticket-preview-container" style="max-width: ${paperSize}; margin: 0 auto;">${ticketHtml}</div>`;
            TicketRenderer.initGraphics(s, 'ticket-preview-container');
        }
    } catch (error) {
        content.innerHTML = `<div style="text-align: center; padding: 2rem; color: red;">Error al cargar el ticket: ${error.message}</div>`;
    }
}

// 🛡️ CORRECCIÓN: Lee el layout de localStorage para imprimir
window.printCurrentTicket = function() {
    if (!currentSaleData) {
        UI.notify('No hay datos de venta para imprimir.', 'error');
        return;
    }

    let layout = null;
    let paperSize = '80mm';
    const savedLayout = localStorage.getItem('erp_tumi_ticket_layout');
    if (savedLayout) {
        try {
            const parsed = JSON.parse(savedLayout);
            if (parsed.layout_config && parsed.layout_config.length > 0) {
                layout = parsed.layout_config;
                if (parsed.paperSize) paperSize = parsed.paperSize;
            }
        } catch (e) {}
    }
    // Fallback básico
    if (!layout) {
        layout = [
            { type: 'header', config: { content: 'ERP TUMI', align: 'center', fontSize: 16, bold: 1 } },
            { type: 'header', config: { content: 'RUC: 20123456789', align: 'center', fontSize: 12, bold: 0 } },
            { type: 'table_header', config: { content: '', align: 'center', fontSize: 12, bold: 1 } },
            { type: 'item_row', config: { content: '', align: 'center', fontSize: 10, bold: 0 } },
            { type: 'total_row', config: { content: '', align: 'center', fontSize: 12, bold: 1 } },
            { type: 'footer', config: { content: '¡Gracias por su preferencia!', align: 'center', fontSize: 10, bold: 0 } }
        ];
    }

    const html = TicketRenderer.render(layout, currentSaleData, paperSize);
    const previewWindow = window.open('', '_blank', 'width=500,height=700');

    if (!previewWindow) {
        UI.notify('🚫 El bloqueador de ventanas emergentes impidió abrir la previsualización. Permite las ventanas emergentes para este sitio.', 'error');
        return;
    }

    previewWindow.document.write(`
        <html><head><title>Ticket de Venta</title>
        <style>
            body { margin:0; padding:0; background:#f5f5f5; display:flex; justify-content:center; align-items:center; min-height:100vh; }
            #ticket-wrapper { background:white; padding:20px; box-shadow:0 2px 10px rgba(0,0,0,0.1); }
        </style>
        </head><body>
        <div id="ticket-wrapper">${html}</div>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"><\/script>
        <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"><\/script>
        <script>
            const saleData = ${JSON.stringify(currentSaleData)};
            TicketRenderer.initGraphics(saleData, 'ticket-wrapper');
        <\/script>
        </body></html>
    `);
    previewWindow.document.close();

    setTimeout(() => {
        previewWindow.focus();
        previewWindow.print();
    }, 1000);
};

async function voidSale(id) {
    if (!confirm('¿Estás seguro de anular esta venta? Esta acción no se puede deshacer.')) return;
    try {
        const response = await API.post(`api/sales/${id}/void`);
        if (response.success) {
            UI.notify('✅ Venta anulada correctamente', 'success');
            await loadSales();
        }
    } catch (error) {}
}

function closeModal(id) { document.getElementById(id).style.display = 'none'; }

// ==========================================
// 🛑 COLA DE PEDIDOS (Carga, renderizado, edición y anulación)
// ==========================================

async function loadOrders() {
    try {
        const response = await API.get('api/orders');
        if (response.success) {
            orders = response.data || [];
            renderOrders(orders);
        }
    } catch (error) {
        console.error('Error cargando pedidos:', error);
    }
}

function renderOrders(list) {
    document.getElementById('orders-pending').innerHTML = '';
    document.getElementById('orders-preparing').innerHTML = '';
    document.getElementById('orders-ready').innerHTML = '';
    document.getElementById('orders-delivered').innerHTML = '';

    if (!list || list.length === 0) {
        document.querySelectorAll('#ordersSection .order-column').forEach(col => {
            col.innerHTML += `<div class="empty-msg" style="text-align:center; color:#999; padding:20px;">Sin pedidos</div>`;
        });
        return;
    }

    list.forEach(order => {
        const card = document.createElement('div');
        card.className = `order-card ${order.status}`;
        card.style.cssText = 'background:white; border-radius:6px; padding:15px; margin-bottom:10px; box-shadow:0 2px 5px rgba(0,0,0,0.1); border-left:4px solid #007bff;';
        
        const date = new Date(order.created_at);
        const timeStr = date.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' });

        let itemsHtml = '';
        if (order.items && order.items.length > 0) {
            itemsHtml = order.items.map(item => 
                `<div style="font-size:0.85rem;">${item.quantity} x ${item.product_name || 'Producto ID ' + item.product_id}</div>`
            ).join('');
        } else {
            itemsHtml = '<div class="text-muted" style="font-size:0.85rem;">Sin detalles</div>';
        }

        card.innerHTML = `
            <div style="display:flex; justify-content:space-between;">
                <span style="font-weight:bold; color:#333;">Pedido #${order.id}</span>
                <span style="font-size:0.75rem; color:#999;">${timeStr}</span>
            </div>
            <h4 style="margin:0 0 5px 0; font-size:0.9rem; color:#555;">${order.table_number ? 'Mesa ' + order.table_number : order.order_type || 'Local'}</h4>
            <div style="font-size:0.85rem; margin:5px 0; color:#666;">${itemsHtml}</div>
            <div style="display:flex; gap:5px; margin-top:10px; flex-wrap:wrap;">
                ${renderOrderStatusButtons(order)}
                <button class="btn btn-warning" onclick="openEditOrderModal(${order.id})" style="padding:5px 10px; border:none; border-radius:4px; cursor:pointer; font-size:0.8rem; background:#ffc107; color:black;">✏️ Editar</button>
                <button class="btn btn-danger" onclick="cancelOrder(${order.id})" style="padding:5px 10px; border:none; border-radius:4px; cursor:pointer; font-size:0.8rem; background:#dc3545; color:white;">🗑️ Anular</button>
            </div>
        `;

        const column = document.getElementById(`orders-${order.status}`);
        if (column) column.appendChild(card);
    });
}

function renderOrderStatusButtons(order) {
    let buttons = '';
    if (order.status === 'pending') {
        buttons += `<button class="btn btn-status" onclick="updateOrderStatus(${order.id}, 'preparing')" style="padding:5px 10px; border:none; border-radius:4px; cursor:pointer; font-size:0.8rem; background:#007bff; color:white;">Tomar</button>`;
    } else if (order.status === 'preparing') {
        buttons += `<button class="btn btn-success" onclick="updateOrderStatus(${order.id}, 'ready')" style="padding:5px 10px; border:none; border-radius:4px; cursor:pointer; font-size:0.8rem; background:#28a745; color:white;">Terminado</button>`;
    } else if (order.status === 'ready') {
        buttons += `<button class="btn btn-success" onclick="updateOrderStatus(${order.id}, 'delivered')" style="padding:5px 10px; border:none; border-radius:4px; cursor:pointer; font-size:0.8rem; background:#28a745; color:white;">Entregado</button>`;
        buttons += `<button class="btn btn-primary" onclick="openOrderPaymentModal(${order.id})" style="padding:5px 10px; border:none; border-radius:4px; cursor:pointer; font-size:0.8rem; background:var(--primary); color:white;">💳 Facturar y Cobrar</button>`;
    } else if (order.status === 'delivered') {
        buttons += `<span style="font-size:0.8rem; color:#999;">Completado</span>`;
        buttons += `<button class="btn btn-primary" onclick="openOrderPaymentModal(${order.id})" style="padding:5px 10px; border:none; border-radius:4px; cursor:pointer; font-size:0.8rem; background:var(--primary); color:white;">💳 Facturar y Cobrar</button>`;
    }
    return buttons;
}

window.updateOrderStatus = async function(id, status) {
    const token = localStorage.getItem('erp_tumi_bearer');
    try {
        const response = await fetch(`/erp_db/public/api/orders/${id}/status`, {
            method: 'PUT',
            headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' },
            body: JSON.stringify({ status: status })
        });
        if (!response.ok) throw new Error('Error al actualizar estado');
        await response.json();
        loadOrders();
    } catch (error) {
        console.error('Error:', error);
        alert('Error al cambiar estado: ' + error.message);
    }
};

window.cancelOrder = async function(id) {
    if (!confirm('¿Estás seguro de anular este pedido? Se eliminará de la cola.')) return;
    const token = localStorage.getItem('erp_tumi_bearer');
    try {
        const response = await fetch(`/erp_db/public/api/orders/${id}`, {
            method: 'DELETE',
            headers: { 'Authorization': 'Bearer ' + token }
        });
        if (!response.ok) throw new Error('Error al anular');
        await response.json();
        loadOrders();
    } catch (error) {
        console.error('Error:', error);
        alert('Error al anular: ' + error.message);
    }
};

window.switchSalesView = function(view) {
    const salesSection = document.getElementById('salesSection');
    const ordersSection = document.getElementById('ordersSection');
    const btnSales = document.getElementById('btnViewSales');
    const btnOrders = document.getElementById('btnViewOrders');

    if (view === 'sales') {
        salesSection.style.display = 'block';
        ordersSection.style.display = 'none';
        btnSales.className = 'btn btn-primary';
        btnOrders.className = 'btn btn-secondary';
        loadSales();
    } else {
        salesSection.style.display = 'none';
        ordersSection.style.display = 'block';
        btnSales.className = 'btn btn-secondary';
        btnOrders.className = 'btn btn-primary';
        loadOrders();
    }
};

// ==========================================
// 🛑 EDICIÓN DE PEDIDOS (Con buscador y selector de equivalencias)
// ==========================================

async function loadProductsForEdit() {
    try {
        const response = await API.get('api/products');
        if (response.success) {
            productsForEdit = response.data || [];
            const ids = productsForEdit.map(p => p.id).join(',');
            if (ids) {
                const equivRes = await API.get(`api/products/equivalencies?ids=${ids}`);
                if (equivRes.success) {
                    equivRes.data.forEach(item => {
                        const productId = item.product_id;
                        if (!equivalenciesForEdit[productId]) {
                            equivalenciesForEdit[productId] = [];
                        }
                        item.equivalencies.forEach(eq => {
                            equivalenciesForEdit[productId].push(eq);
                        });
                    });
                }
            }
        } else {
            UI.notify('❌ Error al cargar productos: ' + response.message, 'error');
        }
    } catch (error) {
        console.error('Error cargando productos para edición:', error);
        const container = document.getElementById('editOrderItemsContainer');
        if (container) {
            container.innerHTML = `<p style="color:var(--danger); text-align:center; padding:1rem;">❌ No se pudieron cargar los productos. Verifique el backend.</p>`;
        }
        UI.notify('❌ Error al cargar productos. Verifique el backend.', 'error');
    }
}

async function openEditOrderModal(orderId) {
    await loadProductsForEdit();

    const token = localStorage.getItem('erp_tumi_bearer');
    try {
        const response = await fetch(`/erp_db/public/api/orders/${orderId}`, {
            headers: { 'Authorization': 'Bearer ' + token }
        });
        if (!response.ok) throw new Error('Error al obtener pedido');
        const data = await response.json();
        if (data.success && data.data) {
            const order = data.data;
            document.getElementById('editOrderId').textContent = order.id;
            document.getElementById('editOrderIdInput').value = order.id;

            const customerSelect = document.getElementById('editOrderCustomer');
            const user = Auth.getUser();
            const customersRes = await API.get('api/customers');
            if (customersRes.success) {
                customerSelect.innerHTML = '<option value="">Sin cliente</option>' +
                    customersRes.data.map(c => `<option value="${c.id}" ${c.id == order.customer_id ? 'selected' : ''}>${c.name}</option>`).join('');
            }

            document.getElementById('editOrderTable').value = order.table_number || '';
            document.getElementById('editOrderNotes').value = order.notes || '';

            const container = document.getElementById('editOrderItemsContainer');
            container.innerHTML = '';
            if (order.items && order.items.length > 0) {
                order.items.forEach((item) => {
                    addEditOrderItemRow(item);
                });
            } else {
                addEditOrderItemRow();
            }
            setupEditProductSearch();

            document.getElementById('editOrderModal').style.display = 'flex';
        }
    } catch (error) {
        console.error('Error cargando pedido para edición:', error);
        alert('Error al cargar pedido: ' + error.message);
    }
}

function setupEditOrderItemRow(row) {
    const searchInput = row.querySelector('.itemProductSearch');
    const productSelect = row.querySelector('.itemProduct');
    const unitSelect = row.querySelector('.itemUnit');

    const productsHTML = '<option value="">Seleccionar...</option>' + productsForEdit.map(p => `<option value="${p.id}">${p.name} (${p.sku})</option>`).join('');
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
        updateEditUnitOptions(productId, unitSelect);
    });
}

function updateEditUnitOptions(productId, unitSelect) {
    const product = productsForEdit.find(p => p.id === productId);
    unitSelect.innerHTML = '<option value="">Unidad...</option>';
    if (!product) return;

    const baseOpt = document.createElement('option');
    baseOpt.value = product.base_unit_id;
    baseOpt.textContent = product.unit_name || 'Unidad Base';
    baseOpt.dataset.factor = 1;
    unitSelect.appendChild(baseOpt);

    const eqs = equivalenciesForEdit[productId] || [];
    eqs.forEach(eq => {
        const opt = document.createElement('option');
        opt.value = eq.alternative_unit_id;
        opt.textContent = `${eq.unit_name} (Factor: ${eq.conversion_factor})`;
        opt.dataset.factor = eq.conversion_factor;
        unitSelect.appendChild(opt);
    });
}

function addEditOrderItemRow(item = null) {
    const container = document.getElementById('editOrderItemsContainer');
    const row = document.createElement('div');
    row.className = 'edit-order-item-row';
    row.style.cssText = 'display:flex; flex-direction:column; gap:0.25rem; margin-bottom:1rem; border-bottom:1px solid var(--border); padding-bottom:10px;';

    row.innerHTML = `
        <div style="display:flex; gap:0.5rem; width:100%; align-items:center;">
            <input type="text" class="itemProductSearch" placeholder="🔍 Buscar producto..." style="flex:1.5; padding:0.25rem; border:1px solid var(--border); border-radius:4px;">
            <select class="itemProduct" required style="flex:2; padding:0.25rem; border:1px solid var(--border); border-radius:4px;"><option value="">Seleccionar...</option></select>
            <select class="itemUnit" required style="flex:1; padding:0.25rem; border:1px solid var(--border); border-radius:4px;"><option value="">Unidad...</option></select>
        </div>
        <div style="display:flex; gap:0.5rem; width:100%; align-items:center; margin-top:0.25rem;">
            <input type="number" class="itemQty" placeholder="Cant." step="0.01" style="flex:1; padding:0.25rem; border:1px solid var(--border); border-radius:4px;" required>
            <input type="number" class="itemPrice" placeholder="Precio Unit." step="0.01" style="flex:1; padding:0.25rem; border:1px solid var(--border); border-radius:4px;" required>
            <button type="button" class="btn-icon" onclick="this.closest('.edit-order-item-row').remove()" style="background:var(--danger);color:white; padding:0.25rem 0.5rem; border:none; border-radius:4px; cursor:pointer;">✕</button>
        </div>
    `;

    if (item) {
        const productSelect = row.querySelector('.itemProduct');
        const unitSelect = row.querySelector('.itemUnit');
        const qtyInput = row.querySelector('.itemQty');
        const priceInput = row.querySelector('.itemPrice');

        productSelect.value = item.product_id;
        qtyInput.value = item.quantity;
        priceInput.value = item.unit_price;

        setTimeout(() => {
            updateEditUnitOptions(item.product_id, unitSelect);
            if (item.unit_id) unitSelect.value = item.unit_id;
        }, 50);
    }

    setupEditOrderItemRow(row);
    container.appendChild(row);
}

function setupEditProductSearch() {
    const searchInput = document.getElementById('editProductSearch');
    if (!searchInput) return;

    const newSearchInput = searchInput.cloneNode(true);
    searchInput.parentNode.replaceChild(newSearchInput, searchInput);

    newSearchInput.addEventListener('input', function() {
        const query = this.value.toLowerCase().trim();
        const selects = document.querySelectorAll('#editOrderItemsContainer .itemProduct');
        selects.forEach(select => {
            Array.from(select.options).forEach(option => {
                const text = option.textContent.toLowerCase();
                if (!query || text.includes(query)) {
                    option.style.display = '';
                } else {
                    option.style.display = 'none';
                }
            });
            if (select.selectedOptions.length > 0 && select.selectedOptions[0].style.display === 'none') {
                select.value = '';
                select.dispatchEvent(new Event('change'));
            }
        });
    });
}

function setupEditOrderListeners() {
    document.getElementById('btnSaveEditOrder').addEventListener('click', saveEditOrder);
}

async function saveEditOrder() {
    const id = document.getElementById('editOrderIdInput').value;
    const customerId = document.getElementById('editOrderCustomer').value || null;
    const tableNumber = document.getElementById('editOrderTable').value || null;
    const notes = document.getElementById('editOrderNotes').value || null;

    const items = [];
    document.querySelectorAll('#editOrderItemsContainer .edit-order-item-row').forEach(row => {
        const productId = parseInt(row.querySelector('.itemProduct').value);
        const unitSelect = row.querySelector('.itemUnit');
        const unitId = parseInt(unitSelect.value);
        const factor = unitSelect.selectedOptions[0]?.dataset?.factor || 1;
        const quantity = parseFloat(row.querySelector('.itemQty').value);
        const unitPrice = parseFloat(row.querySelector('.itemPrice').value);
        if (productId && unitId && quantity > 0) {
            items.push({
                product_id: productId,
                unit_id: unitId,
                quantity: quantity,
                unit_price: unitPrice,
                conversion_factor: factor
            });
        }
    });

    if (items.length === 0) {
        UI.notify('El pedido debe tener al menos un item.', 'warning');
        return;
    }

    const token = localStorage.getItem('erp_tumi_bearer');
    try {
        const response = await fetch(`/erp_db/public/api/orders/${id}`, {
            method: 'PUT',
            headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' },
            body: JSON.stringify({
                customer_id: customerId,
                table_number: tableNumber,
                notes: notes,
                items: items
            })
        });
        if (!response.ok) throw new Error('Error al actualizar pedido');
        const data = await response.json();
        if (data.success) {
            UI.notify('✅ Pedido actualizado correctamente.', 'success');
            closeModal('editOrderModal');
            loadOrders();
        } else {
            UI.notify('❌ Error: ' + data.message, 'error');
        }
    } catch (error) {
        console.error('Error guardando edición:', error);
        UI.notify('❌ Error: ' + error.message, 'error');
    }
}

// ==========================================
// 🛑 PROCESO DE PAGO Y FACTURACIÓN
// ==========================================

function openOrderPaymentModal(orderId) {
    currentOrderToPay = orderId;
    const modal = document.getElementById('orderPaymentModal');
    const container = document.getElementById('orderPaymentRowsContainer');
    
    const order = orders.find(o => o.id === orderId);
    if (!order) {
        UI.notify('Pedido no encontrado', 'error');
        return;
    }

    document.getElementById('orderModalTotal').textContent = `S/ ${parseFloat(order.total || 0).toFixed(2)}`;
    document.getElementById('orderPaymentRowsContainer').innerHTML = '';
    
    const customerSelect = document.getElementById('orderCustomerSelect');
    const user = Auth.getUser();
    API.get('api/customers').then(res => {
        if (res.success) {
            customerSelect.innerHTML = '<option value="">Sin cliente (Consumidor Final)</option>' +
                res.data.map(c => `<option value="${c.id}" ${c.id == order.customer_id ? 'selected' : ''}>${c.name}</option>`).join('');
        }
    });

    addOrderPaymentRow();
    updateOrderPaymentSummary();
    modal.style.display = 'flex';
}

function addOrderPaymentRow() {
    const container = document.getElementById('orderPaymentRowsContainer');
    const row = document.createElement('div');
    row.className = 'payment-row';
    row.style.cssText = 'display:flex; gap:0.5rem; margin-bottom:0.5rem; align-items:center;';
    
    const select = document.createElement('select');
    select.className = 'payment-method-select';
    select.style.cssText = 'flex:2; padding:0.5rem; border:1px solid var(--border); border-radius:4px;';
    ['cash', 'card', 'transfer', 'yape', 'plin'].forEach(m => {
        const opt = document.createElement('option');
        opt.value = m;
        opt.textContent = m.charAt(0).toUpperCase() + m.slice(1);
        select.appendChild(opt);
    });

    const inputAmount = document.createElement('input');
    inputAmount.type = 'number';
    inputAmount.step = '0.01';
    inputAmount.className = 'payment-amount';
    inputAmount.placeholder = 'Monto';
    inputAmount.style.cssText = 'flex:1; padding:0.5rem; border:1px solid var(--border); border-radius:4px;';
    inputAmount.addEventListener('input', updateOrderPaymentSummary);

    const inputRef = document.createElement('input');
    inputRef.type = 'text';
    inputRef.className = 'payment-ref';
    inputRef.placeholder = 'Nro. Ref.';
    inputRef.style.cssText = 'flex:1; padding:0.5rem; border:1px solid var(--border); border-radius:4px;';

    const btnRemove = document.createElement('button');
    btnRemove.type = 'button';
    btnRemove.className = 'btn-icon danger';
    btnRemove.innerHTML = '✕';
    btnRemove.style.cssText = 'flex:0 0 30px; height:30px;';
    btnRemove.onclick = function() { 
        this.closest('.payment-row').remove(); 
        updateOrderPaymentSummary(); 
    };

    row.appendChild(select);
    row.appendChild(inputAmount);
    row.appendChild(inputRef);
    row.appendChild(btnRemove);
    container.appendChild(row);
    inputAmount.focus();
}

function updateOrderPaymentSummary() {
    const rows = document.querySelectorAll('#orderPaymentRowsContainer .payment-row');
    let totalPayed = 0;
    rows.forEach(row => {
        const amount = parseFloat(row.querySelector('.payment-amount').value);
        if (!isNaN(amount)) totalPayed += amount;
    });

    const total = parseFloat(document.getElementById('orderModalTotal').textContent.replace('S/ ', '').trim());
    const remaining = total - totalPayed;

    document.getElementById('orderTotalPaidDisplay').textContent = `S/ ${totalPayed.toFixed(2)}`;
    document.getElementById('orderRemainingDisplay').textContent = `S/ ${remaining.toFixed(2)}`;
    document.getElementById('orderRemainingDisplay').style.color = remaining > 0 ? 'var(--primary)' : 'var(--success)';
}

function setupOrderPaymentListeners() {
    document.getElementById('btnConfirmOrderPayment').addEventListener('click', processOrderPayment);
}

async function processOrderPayment() {
    if (!currentOrderToPay) {
        UI.notify('No hay pedido seleccionado', 'error');
        return;
    }

    const rows = document.querySelectorAll('#orderPaymentRowsContainer .payment-row');
    const payments = [];
    let totalAmount = 0;
    rows.forEach(row => {
        const method = row.querySelector('.payment-method-select').value;
        const amount = parseFloat(row.querySelector('.payment-amount').value);
        const ref = row.querySelector('.payment-ref').value || null;
        if (amount > 0) {
            payments.push({ payment_method: method, amount: amount, reference_number: ref });
            totalAmount += amount;
        }
    });

    const expectedTotal = parseFloat(document.getElementById('orderModalTotal').textContent.replace('S/ ', '').trim());
    if (totalAmount < expectedTotal) {
        UI.notify(`El monto total pagado (S/ ${totalAmount.toFixed(2)}) no cubre el total de la venta (S/ ${expectedTotal.toFixed(2)}).`, 'warning');
        return;
    }

    const data = {
        customer_id: parseInt(document.getElementById('orderCustomerSelect').value) || null,
        document_type: document.getElementById('orderDocType').value,
        series: document.getElementById('orderSeries').value,
        tax_mode: document.getElementById('orderTaxMode').value,
        payments: payments
    };

    try {
        const response = await API.post(`api/orders/${currentOrderToPay}/process-to-sale`, data);
        if (response.success) {
            UI.notify('✅ Pedido facturado y cobrado exitosamente', 'success');
            closeModal('orderPaymentModal');
            loadOrders();
            currentOrderToPay = null;
        } else {
            UI.notify('❌ Error: ' + response.message, 'error');
        }
    } catch (error) {
        UI.notify('❌ Error al procesar el pago: ' + error.message, 'error');
    }
}