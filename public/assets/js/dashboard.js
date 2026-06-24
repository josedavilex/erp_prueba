/**
 * Dashboard - Lógica del Dashboard Principal
 */
document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    
    await loadDashboard();
    updateDate();
});

async function loadDashboard() {
    try {
        // Cargar KPIs principales (Ahora con nombres reales)
        const kpiResponse = await API.get('api/dashboard');
        if (kpiResponse.success && kpiResponse.data) {
            const { stats, user } = kpiResponse.data;
            // KPIs superiores
            document.getElementById('kpiVentasHoy').textContent = formatCurrency(stats.ventas_hoy);
            document.getElementById('kpiVentasMes').textContent = formatCurrency(stats.ventas_mes);
            document.getElementById('kpiStockBajo').textContent = stats.productos_stock_bajo;
            document.getElementById('kpiCreditosMorosos').textContent = stats.creditos_morosos;
            document.getElementById('kpiClientes').textContent = stats.total_clientes;
            document.getElementById('kpiProductos').textContent = stats.total_productos;
            
            // 🛡️ CORRECCIÓN: Resumen del sistema con nombres reales
            document.getElementById('statEmpresa').textContent = stats.empresa;
            document.getElementById('statSucursal').textContent = stats.sucursal;
            document.getElementById('statAlmacen').textContent = stats.almacen;
            document.getElementById('statRol').textContent = stats.rol;
        }

        // Cargar estadísticas adicionales (usuarios, proveedores)
        const [usersRes, providersRes] = await Promise.all([
            API.get('api/users'),
            API.get('api/providers')
        ]);
        if (usersRes.success) document.getElementById('statUsuarios').textContent = usersRes.data.length;
        if (providersRes.success) document.getElementById('statProveedores').textContent = providersRes.data.length;

        // Cargar actividad reciente (últimos 5 registros de cada módulo)
        const activityContainer = document.getElementById('recentActivity');
        activityContainer.innerHTML = '<p class="empty-state">Cargando actividad...</p>';

        const [salesRes, purchasesRes, creditsRes, productsRes] = await Promise.all([
            API.get('api/sales'),
            API.get('api/purchases'),
            API.get('api/credits'),
            API.get('api/products')
        ]);

        let activityItems = [];

        // Ventas recientes
        if (salesRes.success && salesRes.data) {
            salesRes.data.slice(0, 5).forEach(s => {
                activityItems.push({
                    type: 'sale',
                    icon: '📄',
                    title: `Venta ${s.series}-${s.number}`,
                    detail: `Cliente: ${s.customer_name || 'Consumidor Final'} | Total: S/ ${parseFloat(s.total_amount).toFixed(2)}`,
                    time: new Date(s.created_at).toLocaleString('es-PE')
                });
            });
        }

        // Compras recientes
        if (purchasesRes.success && purchasesRes.data) {
            purchasesRes.data.slice(0, 5).forEach(p => {
                activityItems.push({
                    type: 'purchase',
                    icon: '📥',
                    title: `Compra ${p.document_type.toUpperCase()} ${p.document_number}`,
                    detail: `Proveedor: ${p.provider_name || p.supplier_id || '-'} | Total: S/ ${parseFloat(p.total).toFixed(2)}`,
                    time: new Date(p.created_at).toLocaleString('es-PE')
                });
            });
        }

        // Créditos recientes
        if (creditsRes.success && creditsRes.data) {
            creditsRes.data.slice(0, 5).forEach(c => {
                const pending = parseFloat(c.total_debt) - parseFloat(c.paid_amount);
                activityItems.push({
                    type: 'credit',
                    icon: '💳',
                    title: `Crédito #${c.id}`,
                    detail: `Cliente: ${c.customer_name || '-'} | Pendiente: S/ ${pending.toFixed(2)}`,
                    time: new Date(c.created_at).toLocaleString('es-PE')
                });
            });
        }

        // Productos recientes (creados recientemente)
        if (productsRes.success && productsRes.data) {
            productsRes.data.slice(0, 5).forEach(p => {
                activityItems.push({
                    type: 'product',
                    icon: '📦',
                    title: `Producto creado: ${p.name}`,
                    detail: `SKU: ${p.sku || '-'}`,
                    time: new Date(p.created_at).toLocaleString('es-PE')
                });
            });
        }

        activityItems.sort((a, b) => new Date(b.time) - new Date(a.time));
        const recent = activityItems.slice(0, 10);

        if (recent.length === 0) {
            activityContainer.innerHTML = '<p class="empty-state">No hay actividad reciente.</p>';
        } else {
            activityContainer.innerHTML = recent.map(item => `
                <div class="activity-item">
                    <span class="activity-icon">${item.icon}</span>
                    <div class="activity-content">
                        <div class="activity-title">${item.title}</div>
                        <div class="activity-detail">${item.detail}</div>
                        <div class="activity-time">${item.time}</div>
                    </div>
                </div>
            `).join('');
        }
    } catch (error) {
        console.error('Error cargando dashboard:', error);
    }
}

function updateDate() {
    const dateEl = document.getElementById('currentDate');
    if (dateEl) {
        const now = new Date();
        const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
        dateEl.textContent = now.toLocaleDateString('es-PE', options);
    }
}

function formatCurrency(value) {
    return 'S/ ' + parseFloat(value || 0).toFixed(2);
}