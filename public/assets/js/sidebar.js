/**
 * Sidebar Injector - Inyección dinámica de TODOS los Módulos, Selector de Empresa y Switcher de Temas
 */
document.addEventListener('DOMContentLoaded', () => {
    if (!Auth.requireAuth()) return;
    injectMenuLinks();
    injectSidebarFooterElements();
});

function injectMenuLinks() {
    const nav = document.querySelector('.sidebar-nav');
    if (!nav) return;

    // 🛡️ LISTA MAESTRA DE TODOS LOS MÓDULOS ERP TUMI
    const allModules = [
        { icon: '📊', text: 'Dashboard', href: 'dashboard.html' },
        { icon: '🛒', text: 'Punto de Venta', href: 'pos.html' },
        { icon: '📄', text: 'Ventas', href: 'sales.html' },
        { icon: '📦', text: 'Productos', href: 'products.html' },
        { icon: '🏭', text: 'Inventario', href: 'inventory.html' },
        { icon: '💵', text: 'Caja', href: 'cash.html' },
        { icon: '👤', text: 'Clientes', href: 'customers.html' },
        { icon: '🏭', text: 'Proveedores', href: 'providers.html' },
        { icon: '🏢', text: 'Empresas', href: 'companies.html' },
        { icon: '🏪', text: 'Sucursales', href: 'branches.html' },
        { icon: '📦', text: 'Almacenes', href: 'warehouses.html' },
        { icon: '👥', text: 'Usuarios', href: 'users.html' },
        { icon: '🛡️', text: 'Roles', href: 'roles.html' },
        { icon: '🔑', text: 'Permisos', href: 'permissions.html' },
        { icon: '📥', text: 'Compras', href: 'purchases.html' },
        { icon: '💳', text: 'Créditos', href: 'credits.html' },
        { icon: '🛡️', text: 'Backups', href: 'backups.html' },
        { icon: '🎨', text: 'Editor de Tickets', href: 'ticket-editor.html' },
        { icon: '📈', text: 'Reportes', href: 'reports.html' },
        { icon: '📦', text: 'Guías Remisión', href: 'guias-remision.html' }
    ];

    const currentPath = window.location.pathname.split('/').pop();

    // Limpiar el nav e inyectar TODOS los módulos desde cero (para evitar duplicados y errores de caché)
    nav.innerHTML = '';
    allModules.forEach(link => {
        const a = document.createElement('a');
        a.href = link.href;
        a.className = 'nav-item';
        if (currentPath === link.href) {
            a.classList.add('active');
        }
        a.innerHTML = `<span class="nav-icon">${link.icon}</span><span>${link.text}</span>`;
        nav.appendChild(a);
    });
}

function injectSidebarFooterElements() {
    const footer = document.querySelector('.sidebar-footer');
    if (!footer) return;

    const user = Auth.getUser();
    const isSuperAdmin = user?.role_id === 1;

    // 1. Inyectar Theme Switcher (Siempre visible)
    const themeHtml = `
        <div class="theme-switcher" style="padding: 1rem 0; border-top: 1px solid rgba(255, 255, 255, 0.1);">
            <label style="color: rgba(255, 255, 255, 0.6); font-size: 0.75rem; display:block; margin-bottom: 0.25rem;">Tema Visual:</label>
            <div style="display: flex; gap: 0.5rem;">
                <button class="theme-btn" data-theme="light" style="flex:1; background:rgba(255,255,255,0.1); color:white; border:none; padding:0.25rem; border-radius:4px; cursor:pointer;">☀️ Claro</button>
                <button class="theme-btn" data-theme="dark" style="flex:1; background:rgba(255,255,255,0.1); color:white; border:none; padding:0.25rem; border-radius:4px; cursor:pointer;">🌙 Oscuro</button>
            </div>
            <div style="display: flex; gap: 0.25rem; margin-top: 0.25rem;">
                <button class="theme-btn" data-color="#6366f1" style="flex:1; background:#6366f1; color:white; border:none; padding:0.25rem; border-radius:4px; cursor:pointer;">Azul</button>
                <button class="theme-btn" data-color="#10b981" style="flex:1; background:#10b981; color:white; border:none; padding:0.25rem; border-radius:4px; cursor:pointer;">Verde</button>
                <button class="theme-btn" data-color="#ef4444" style="flex:1; background:#ef4444; color:white; border:none; padding:0.25rem; border-radius:4px; cursor:pointer;">Rojo</button>
            </div>
        </div>
    `;
    
    const logoutBtn = footer.querySelector('#logoutBtn');
    if (logoutBtn) {
        logoutBtn.insertAdjacentHTML('beforebegin', themeHtml);
    } else {
        footer.insertAdjacentHTML('beforeend', themeHtml);
    }

    // 2. Inyectar Selector de Empresa (SOLO si es Super Admin)
    if (isSuperAdmin) {
        const companyHtml = `
            <div class="company-selector">
                <label style="color: rgba(255, 255, 255, 0.6); font-size: 0.75rem; display:block; margin-bottom: 0.25rem;">Empresa Activa:</label>
                <select id="companySelector" style="width:100%; background: rgba(255, 255, 255, 0.1); color:white; border:none; padding:0.5rem; border-radius:4px;">
                    <option value="">Cargando...</option>
                </select>
            </div>
        `;
        footer.insertAdjacentHTML('afterbegin', companyHtml);
        loadCompanies();
    }

    // 3. Inicializar lógica de los nuevos elementos
    initThemeSwitcher();
}

function initThemeSwitcher() {
    const savedTheme = localStorage.getItem('erp_tumi_theme') || 'light';
    const savedColor = localStorage.getItem('erp_tumi_primary_color') || '#6366f1';
    
    applyTheme(savedTheme);
    applyPrimaryColor(savedColor);
    
    document.querySelectorAll('.theme-btn').forEach(btn => {
        btn.addEventListener('click', (e) => {
            const theme = e.target.dataset.theme;
            if (theme) {
                applyTheme(theme);
                localStorage.setItem('erp_tumi_theme', theme);
            }
            const color = e.target.dataset.color;
            if (color) {
                applyPrimaryColor(color);
                localStorage.setItem('erp_tumi_primary_color', color);
            }
        });
    });
}

function applyTheme(theme) {
    if (theme === 'dark') {
        document.documentElement.setAttribute('data-theme', 'dark');
    } else {
        document.documentElement.removeAttribute('data-theme');
    }
}

function applyPrimaryColor(color) {
    document.documentElement.style.setProperty('--primary', color);
    document.documentElement.style.setProperty('--primary-dark', darkenColor(color, 20));
    document.documentElement.style.setProperty('--primary-light', lightenColor(color, 40));
}

function darkenColor(hex, percent) {
    const num = parseInt(hex.replace('#', ''), 16);
    const amt = Math.round(2.55 * percent);
    const R = Math.max((num >> 16) - amt, 0);
    const G = Math.max((num >> 8 & 0x00FF) - amt, 0);
    const B = Math.max((num & 0x0000FF) - amt, 0);
    return `#${(1 << 24 | R << 16 | G << 8 | B).toString(16).slice(1)}`;
}

function lightenColor(hex, percent) {
    const num = parseInt(hex.replace('#', ''), 16);
    const amt = Math.round(2.55 * percent);
    const R = Math.min((num >> 16) + amt, 255);
    const G = Math.min((num >> 8 & 0x00FF) + amt, 255);
    const B = Math.min((num & 0x0000FF) + amt, 255);
    return `#${(1 << 24 | R << 16 | G << 8 | B).toString(16).slice(1)}`;
}

async function loadCompanies() {
    try {
        const response = await API.get('api/companies');
        if (response.success) {
            const companies = response.data || [];
            const select = document.getElementById('companySelector');
            if (select && companies.length > 0) {
                const user = Auth.getUser();
                const savedCompanyId = localStorage.getItem('erp_tumi_selected_company') || user.company_id;
                
                select.innerHTML = companies.map(c => 
                    `<option value="${c.id}" ${c.id == savedCompanyId ? 'selected' : ''}>${c.business_name}</option>`
                ).join('');
                
                select.addEventListener('change', (e) => {
                    const newCompanyId = e.target.value;
                    localStorage.setItem('erp_tumi_selected_company', newCompanyId);
                    UI.notify('Cambiando de empresa. Recargando...', 'info');
                    location.reload();
                });
            }
        }
    } catch (error) { console.error('Error cargando empresas:', error); }
}