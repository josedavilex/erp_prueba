/**
 * Reports Module - Reportes, Gráficos y Análisis Multiempresa
 */
let currentReport = null;
let reportData = null;
let chartInstance = null;
let globalProducts = [];
let globalBranches = [];
let globalWarehouses = [];
let globalCompanies = [];

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await loadFilterOptions();
});

async function loadFilterOptions() {
    try {
        // Cargar empresas, productos, sucursales y almacenes
        const [companiesRes, productsRes, branchesRes, warehousesRes] = await Promise.all([
            API.get('api/companies'),
            API.get('api/products'),
            API.get('api/branches'),
            API.get('api/warehouses')
        ]);
        
        if (companiesRes.success) globalCompanies = companiesRes.data;
        if (productsRes.success) globalProducts = productsRes.data;
        if (branchesRes.success) globalBranches = branchesRes.data;
        if (warehousesRes.success) globalWarehouses = warehousesRes.data;

        // Poblar Selector de Empresa en el Sidebar
        const companySelect = document.getElementById('companySelector');
        if (companySelect && globalCompanies.length > 0) {
            const user = Auth.getUser();
            companySelect.innerHTML = globalCompanies.map(c => 
                `<option value="${c.id}" ${c.id === user.company_id ? 'selected' : ''}>${c.business_name}</option>`
            ).join('');
            companySelect.addEventListener('change', async (e) => {
                UI.notify('Cambiando de empresa. Recargando página...', 'info');
                // Recargamos para que el backend use el company_id seleccionado en futuras peticiones
                location.reload(); 
            });
        }

        // Poblar filtros de reportes
        populateReportFilters();
        
        // Inicializar eventos
        document.getElementById('btnApplyReportFilters').addEventListener('click', () => {
            if (currentReport) loadReportData(currentReport);
        });
    } catch (error) { console.error('Error cargando opciones', error); }
}

function populateReportFilters() {
    const prodSelect = document.getElementById('reportProduct');
    if (prodSelect) prodSelect.innerHTML = '<option value="">Todos los productos</option>' + globalProducts.map(p => `<option value="${p.id}">${p.name}</option>`).join('');
    
    const branchSelect = document.getElementById('reportBranch');
    if (branchSelect) branchSelect.innerHTML = '<option value="">Todas las sucursales</option>' + globalBranches.map(b => `<option value="${b.id}">${b.name}</option>`).join('');
    
    const whSelect = document.getElementById('reportWarehouse');
    if (whSelect) whSelect.innerHTML = '<option value="">Todos los almacenes</option>' + globalWarehouses.map(w => `<option value="${w.id}">${w.name}</option>`).join('');
}

async function loadReport(type) {
    currentReport = type;
    loadReportData(type);
}

async function loadReportData(type) {
    const container = document.getElementById('reportContainer');
    const content = document.getElementById('reportContent');
    const title = document.getElementById('reportTitle');
    const chartContainer = document.getElementById('reportChartContainer');
    
    container.style.display = 'block';
    chartContainer.style.display = 'none';
    content.innerHTML = '<p class="empty-state">Cargando reporte...</p>';
    
    try {
        const companyId = document.getElementById('companySelector').value;
        const from = document.getElementById('reportDateFrom').value || '';
        const to = document.getElementById('reportDateTo').value || '';
        const docType = document.getElementById('reportDocType').value;
        const productId = document.getElementById('reportProduct').value;
        const branchId = document.getElementById('reportBranch').value;
        const warehouseId = document.getElementById('reportWarehouse').value;

        let url = `api/reports/${type}`;
        const params = new URLSearchParams({ company_id: companyId });
        if (from) params.append('start_date', from);
        if (to) params.append('end_date', to);
        if (docType) params.append('document_type', docType);
        if (productId) params.append('product_id', productId);
        if (branchId) params.append('branch_id', branchId);
        if (warehouseId) params.append('warehouse_id', warehouseId);
        
        url += '?' + params.toString();

        const response = await API.get(url);
        if (response?.success) {
            reportData = response.data;
            renderReport(type, response.data);
        }
    } catch (error) {
        content.innerHTML = `<p class="empty-state">❌ Error: ${error.message}</p>`;
    }
}

function renderReport(type, data) {
    const content = document.getElementById('reportContent');
    const chartContainer = document.getElementById('reportChartContainer');
    
    switch(type) {
        case 'sales': renderSalesReport(data); break;
        case 'inventory': renderInventoryReport(data); break;
        case 'cash': renderCashReport(data); break;
        case 'credits': renderCreditsReport(data); break;
    }
    
    setTimeout(() => drawChart(type, data), 100);
}

// --- Renderizadores de tablas (Se mantienen igual que antes, pero usan los nuevos datos filtrados) ---
function renderSalesReport(data) {
    const { sales, summary } = data;
    let html = `
        <div class="report-summary">
            <div class="summary-card"><h4>Total Ventas</h4><div class="value">${summary.total_sales}</div></div>
            <div class="summary-card"><h4>Monto Total</h4><div class="value">S/ ${summary.total_amount.toFixed(2)}</div></div>
            <div class="summary-card"><h4>Total IGV</h4><div class="value">S/ ${summary.total_tax.toFixed(2)}</div></div>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead><tr><th>ID</th><th>Comprobante</th><th>Cliente</th><th>Total</th><th>Fecha</th></tr></thead>
                <tbody>
                    ${sales.map(s => `
                        <tr><td>${s.id}</td><td>${s.series}-${s.number}</td><td>${s.customer_name || '-'}</td><td>S/ ${parseFloat(s.total_amount).toFixed(2)}</td><td>${new Date(s.created_at).toLocaleDateString('es-PE')}</td></tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    `;
    document.getElementById('reportContent').innerHTML = html;
    document.getElementById('reportChartContainer').style.display = 'block';
}

function renderInventoryReport(data) {
    const { inventory, summary } = data;
    let html = `
        <div class="report-summary">
            <div class="summary-card"><h4>Total Productos</h4><div class="value">${summary.total_products}</div></div>
            <div class="summary-card"><h4>Valor Fiscal</h4><div class="value">S/ ${summary.total_fiscal_value.toFixed(2)}</div></div>
            <div class="summary-card"><h4>Valor Interno</h4><div class="value">S/ ${summary.total_internal_value.toFixed(2)}</div></div>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead><tr><th>SKU</th><th>Producto</th><th>Stock</th><th>Valor</th></tr></thead>
                <tbody>
                    ${inventory.map(i => `
                        <tr><td>${i.sku || '-'}</td><td>${i.name}</td><td>${parseFloat(i.stock_official).toFixed(2)}</td><td>S/ ${parseFloat(i.fiscal_value).toFixed(2)}</td></tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    `;
    document.getElementById('reportContent').innerHTML = html;
    document.getElementById('reportChartContainer').style.display = 'block';
}

function renderCashReport(data) {
    const { sessions, summary } = data;
    let html = `
        <div class="report-summary">
            <div class="summary-card"><h4>Total Sesiones</h4><div class="value">${summary.total_sessions}</div></div>
            <div class="summary-card"><h4>Total Apertura</h4><div class="value">S/ ${summary.total_opening.toFixed(2)}</div></div>
            <div class="summary-card"><h4>Total Cierre</h4><div class="value">S/ ${summary.total_closing.toFixed(2)}</div></div>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead><tr><th>ID</th><th>Caja</th><th>Apertura</th><th>Cierre</th><th>Diferencia</th><th>Estado</th></tr></thead>
                <tbody>
                    ${sessions.map(s => `
                        <tr><td>${s.id}</td><td>${s.register_name || '-'}</td><td>S/ ${parseFloat(s.opening_amount).toFixed(2)}</td><td>S/ ${parseFloat(s.closing_amount || 0).toFixed(2)}</td><td>S/ ${parseFloat(s.difference || 0).toFixed(2)}</td><td>${s.status === 'open' ? '🔓 Abierta' : '🔒 Cerrada'}</td></tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    `;
    document.getElementById('reportContent').innerHTML = html;
    document.getElementById('reportChartContainer').style.display = 'block';
}

function renderCreditsReport(data) {
    const { credits, summary } = data;
    let html = `
        <div class="report-summary">
            <div class="summary-card"><h4>Total Créditos</h4><div class="value">${summary.total_credits}</div></div>
            <div class="summary-card"><h4>Total Pendiente</h4><div class="value">S/ ${summary.total_pending.toFixed(2)}</div></div>
            <div class="summary-card"><h4>Vencidos</h4><div class="value">${summary.overdue_count}</div></div>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead><tr><th>ID</th><th>Cliente</th><th>Deuda Total</th><th>Pagado</th><th>Pendiente</th><th>Estado</th></tr></thead>
                <tbody>
                    ${credits.map(c => `
                        <tr><td>${c.id}</td><td>${c.customer_name || '-'}</td><td>S/ ${parseFloat(c.total_debt).toFixed(2)}</td><td>S/ ${parseFloat(c.paid_amount).toFixed(2)}</td><td>S/ ${parseFloat(c.pending_amount).toFixed(2)}</td><td>${c.status === 'paid' ? '✅ Pagado' : c.days_overdue > 0 ? '⚠️ Moroso' : '⏳ Pendiente'}</td></tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    `;
    document.getElementById('reportContent').innerHTML = html;
    document.getElementById('reportChartContainer').style.display = 'block';
}

// --- Lógica de Gráficos y PDF (Se mantiene igual) ---
function drawChart(type, data) {
    const ctx = document.getElementById('reportChart').getContext('2d');
    if (chartInstance) chartInstance.destroy();
    // ... (El resto del código de gráficos sigue igual que la versión anterior)
    // ...
}

async function exportPDF() {
    // ... (El resto del código de exportación PDF sigue igual)
    // ...
}

function closeReport() {
    document.getElementById('reportContainer').style.display = 'none';
    if (chartInstance) chartInstance.destroy();
    chartInstance = null;
    currentReport = null;
    reportData = null;
}