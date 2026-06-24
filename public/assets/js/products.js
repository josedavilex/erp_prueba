console.log('✅ PRODUCTS.JS VERSIÓN FINAL CARGADA CORRECTAMENTE');

/**
 * Products Module - Gestión de Productos, Categorías y Equivalencias con Edición Inline
 */
let products = [];
let categories = [];
let units = [];
let editingEquivId = null;

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    
    await Promise.all([
        loadProducts(),
        loadCategories(),
        loadUnits()
    ]);
    
    setupEventListeners();
});

async function loadProducts() {
    try {
        const response = await API.get('api/products');
        if (response.success) {
            products = response.data || [];
            renderProducts(products);
        }
    } catch (error) {
        console.error('Error cargando productos:', error);
    }
}

async function loadCategories() {
    try {
        const response = await API.get('api/categories');
        if (response.success) {
            categories = response.data || [];
            populateCategorySelects();
        }
    } catch (error) {
        console.error('Error cargando categorías:', error);
    }
}

async function loadUnits() {
    try {
        const response = await API.get('api/unit-measures');
        if (response.success) {
            units = response.data || [];
            populateUnitSelect();
        }
    } catch (error) {
        console.error('Error cargando unidades:', error);
    }
}

function populateCategorySelects() {
    const filter = document.getElementById('categoryFilter');
    const form = document.getElementById('productCategory');
    const parentForm = document.getElementById('categoryParent');
    
    const options = categories.map(c => `<option value="${c.id}">${c.name}</option>`).join('');
    
    if (filter) filter.innerHTML = '<option value="">Todas las categorías</option>' + options;
    if (form) form.innerHTML = '<option value="">Seleccionar...</option>' + options;
    if (parentForm) parentForm.innerHTML = '<option value="">Sin padre (Raíz)</option>' + options;
}

function populateUnitSelect() {
    const baseSelect = document.getElementById('productUnit');
    const equivSelect = document.getElementById('equivUnit');
    
    const options = units.map(u => `<option value="${u.id}">${u.name}</option>`).join('');
    
    if (baseSelect) baseSelect.innerHTML = '<option value="">Seleccionar...</option>' + options;
    if (equivSelect) equivSelect.innerHTML = '<option value="">Seleccionar...</option>' + options;
}

function renderProducts(list) {
    const tbody = document.getElementById('productsTableBody');
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" class="empty-state">No se encontraron productos</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(p => `
        <tr>
            <td>${p.id}</td>
            <td><strong>${p.sku || '-'}</strong></td>
            <td>${p.name}</td>
            <td>${p.category_name || '-'}</td>
            <td>${p.unit_name || '-'}</td>
            <td>S/ ${parseFloat(p.retail_price || 0).toFixed(2)}</td>
            <td>${p.stock || 0}</td>
            <td>
                <span class="badge ${p.status === 'active' ? 'badge-success' : 'badge-danger'}" 
                      style="cursor:pointer;" 
                      onclick="toggleProductStatus(${p.id}, '${p.status === 'active' ? 'inactive' : 'active'}')"
                      title="Haz clic para cambiar el estado">
                    ${p.status === 'active' ? 'Activo' : 'Inactivo'}
                </span>
            </td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon" onclick="editProduct(${p.id})" title="Editar">✏️</button>
                    <button class="btn-icon danger" onclick="deleteProduct(${p.id})" title="Eliminar">🗑️</button>
                </div>
            </td>
        </tr>
    `).join('');
}

function setupEventListeners() {
    document.getElementById('btnNewProduct').addEventListener('click', () => openProductModal());
    document.getElementById('btnNewCategory').addEventListener('click', () => openCategoryModal());
    document.getElementById('btnManageCategories').addEventListener('click', () => openManageCategoriesModal());
    
    document.getElementById('searchInput').addEventListener('input', filterProducts);
    document.getElementById('categoryFilter').addEventListener('change', filterProducts);
    document.getElementById('statusFilter').addEventListener('change', filterProducts);
    
    document.getElementById('btnSaveProduct').addEventListener('click', saveProduct);
    document.getElementById('btnSaveCategory').addEventListener('click', saveCategory);
    document.getElementById('btnAddEquiv').addEventListener('click', saveEquivalency);

    document.getElementById('btnNewBaseUnit').addEventListener('click', () => openNewUnitModal('base'));
    document.getElementById('btnNewEquivUnit').addEventListener('click', () => openNewUnitModal('equiv'));
    document.getElementById('btnSaveNewUnit').addEventListener('click', saveNewUnit);
    
    document.getElementById('productCategory').addEventListener('change', (e) => {
        const isNew = !document.getElementById('productId').value;
        if (isNew) autoGenerateFields();
    });
}

function filterProducts() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const category = document.getElementById('categoryFilter').value;
    const status = document.getElementById('statusFilter').value;
    
    const filtered = products.filter(p => {
        const matchSearch = !search || 
            p.name.toLowerCase().includes(search) || 
            (p.sku && p.sku.toLowerCase().includes(search)) ||
            (p.barcode && p.barcode.includes(search));
        const matchCategory = !category || p.category_id == category;
        const matchStatus = !status || p.status === status;
        return matchSearch && matchCategory && matchStatus;
    });
    renderProducts(filtered);
}

function autoGenerateFields() {
    const categoryId = document.getElementById('productCategory').value;
    let prefix = 'GEN';
    if (categoryId) {
        const cat = categories.find(c => c.id == categoryId);
        if (cat) prefix = cat.name.substring(0, 3).toUpperCase();
    }
    const timestamp = Date.now().toString().slice(-6);
    const random = Math.floor(Math.random() * 1000).toString().padStart(3, '0');
    
    document.getElementById('productSku').value = `${prefix}-${timestamp}`;
    document.getElementById('productBarcode').value = Math.floor(Math.random() * 9000000000 + 1000000000).toString();
}

function openProductModal(product = null) {
    document.getElementById('modalTitle').textContent = product ? 'Editar Producto' : 'Nuevo Producto';
    document.getElementById('productId').value = product?.id || '';
    document.getElementById('productName').value = product?.name || '';
    document.getElementById('productSku').value = product?.sku || '';
    document.getElementById('productBarcode').value = product?.barcode || '';
    document.getElementById('productCategory').value = product?.category_id || '';
    document.getElementById('productUnit').value = product?.base_unit_id || '';
    document.getElementById('productType').value = product?.product_type || 'goods';
    document.getElementById('productStatus').value = product?.status || 'active';
    
    document.getElementById('pricePurchase').value = product?.purchase_price || 0;
    document.getElementById('priceRetail').value = product?.retail_price || 0;
    document.getElementById('priceWholesale').value = product?.wholesale_price || 0;
    document.getElementById('priceCredit').value = product?.credit_price || 0;
    
    resetEquivForm();
    document.getElementById('productModal').style.display = 'flex';
    
    if (!product?.id) {
        autoGenerateFields();
        document.getElementById('equivalencyList').innerHTML = '<p class="empty-state">Guarda el producto primero para agregar equivalencias.</p>';
    } else {
        loadEquivalencies(product.id);
    }
}

async function editProduct(id) {
    const product = products.find(p => p.id === id);
    if (product) openProductModal(product);
}

async function toggleProductStatus(id, newStatus) {
    const confirmMsg = newStatus === 'active' 
        ? '¿Estás seguro de activar este producto?' 
        : '¿Estás seguro de desactivar este producto?';
    if (!confirm(confirmMsg)) return;

    try {
        const response = await API.put(`api/products/${id}`, { status: newStatus });
        if (response.success) {
            UI.notify(`✅ Estado cambiado a ${newStatus === 'active' ? 'Activo' : 'Inactivo'}`, 'success');
            await loadProducts();
        }
    } catch (error) {
        UI.notify('❌ Error al cambiar el estado: ' + error.message, 'error');
    }
}

// --- Lógica de Categorías (Crear, Editar, Eliminar) ---
function openCategoryModal(category = null) {
    document.getElementById('categoryModalTitle').textContent = category ? 'Editar Categoría' : 'Nueva Categoría';
    document.getElementById('categoryId').value = category?.id || '';
    document.getElementById('categoryName').value = category?.name || '';
    document.getElementById('categoryParent').value = category?.parent_id || '';
    document.getElementById('categoryModal').style.display = 'flex';
}

async function editCategory(id) {
    const category = categories.find(c => c.id === id);
    if (category) openCategoryModal(category);
}

async function deleteCategory(id) {
    if (!confirm('¿Estás seguro de eliminar esta categoría?')) return;
    try {
        const response = await API.delete(`api/categories/${id}`);
        if (response.success) {
            UI.notify('✅ Categoría eliminada.', 'info');
            await loadCategories();
            await loadProducts();
        }
    } catch (error) {
        UI.notify('❌ Error al eliminar la categoría: ' + error.message, 'error');
    }
}

// --- Lógica de Administración de Categorías (Tabla) ---
function openManageCategoriesModal() {
    document.getElementById('manageCategoryModal').style.display = 'flex';
    renderCategoriesTable();
}

function renderCategoriesTable() {
    const tbody = document.getElementById('categoriesTableBody');
    if (!categories || categories.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="empty-state">No hay categorías registradas.</td></tr>';
        return;
    }
    tbody.innerHTML = categories.map(c => `
        <tr>
            <td>${c.id}</td>
            <td><strong>${c.name}</strong></td>
            <td>${c.parent_id ? 'Subcategoría' : 'Raíz'}</td>
            <td>${c.level || 0}</td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon" onclick="editCategory(${c.id})" title="Editar">✏️</button>
                    <button class="btn-icon danger" onclick="deleteCategory(${c.id})" title="Eliminar">🗑️</button>
                </div>
            </td>
        </tr>
    `).join('');
}

async function saveCategory() {
    const id = document.getElementById('categoryId').value;
    const name = document.getElementById('categoryName').value;
    const parentId = document.getElementById('categoryParent').value || null;
    
    if (!name) {
        UI.notify('El nombre de la categoría es obligatorio', 'warning');
        return;
    }
    
    try {
        let response;
        if (id) {
            response = await API.put(`api/categories/${id}`, { name, parent_id: parentId });
        } else {
            response = await API.post('api/categories', { name, parent_id: parentId });
        }
        
        if (response.success) {
            UI.notify(id ? '✅ Categoría actualizada correctamente' : '✅ Categoría creada correctamente', 'success');
            closeModal('categoryModal');
            closeModal('manageCategoryModal');
            await loadCategories();
            await loadProducts();
        }
    } catch (error) {
        UI.notify('❌ Error al guardar la categoría: ' + error.message, 'error');
    }
}

// --- Lógica de Equivalencias (Formulario Inline) ---
async function loadEquivalencies(productId) {
    const container = document.getElementById('equivalencyList');
    try {
        const response = await API.get(`api/products/${productId}/equivalencies`);
        if (response.success && response.data) {
            const eqs = response.data.equivalencies || [];
            renderEquivalencies(eqs);
        }
    } catch (error) {
        container.innerHTML = `<p style="color:red;text-align:center;">Error al cargar: ${error.message}</p>`;
    }
}

function renderEquivalencies(list) {
    const container = document.getElementById('equivalencyList');
    if (list.length === 0) {
        container.innerHTML = '<p class="empty-state">No hay equivalencias registradas.</p>';
        return;
    }
    
    // Generamos las opciones de unidades para el formulario inline
    const unitOptions = units.map(u => `<option value="${u.id}">${u.name}</option>`).join('');

    let html = '<ul style="list-style:none; padding:0;">';
    list.forEach(eq => {
        html += `
        <li style="padding:0.5rem; background:#f8f9fa; margin-bottom:0.25rem; border-radius:4px; border:1px solid transparent; transition:var(--transition);" id="equiv-li-${eq.id}">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap;">
                <!-- 🛑 EL BLOQUE DE TEXTO AHORA ES CLIQUEABLE PARA DESPLEGAR LA EDICIÓN -->
                <div onclick="toggleEquivEdit(${eq.id})" style="cursor:pointer; flex:1;">
                    <span><strong>${eq.unit_name}</strong> (Factor: ${eq.conversion_factor}) ${eq.barcode ? `- Cód: ${eq.barcode}` : ''}</span>
                    <br>
                    <span style="font-size:0.8rem; color:var(--text-secondary);">
                        Púb: S/ ${parseFloat(eq.retail_price || 0).toFixed(2)} | 
                        May: S/ ${parseFloat(eq.wholesale_price || 0).toFixed(2)} | 
                        Créd: S/ ${parseFloat(eq.credit_price || 0).toFixed(2)}
                    </span>
                </div>
                <div>
                    <button class="btn-icon" onclick="toggleEquivEdit(${eq.id})" title="Editar en línea">✏️</button>
                    <button class="btn-icon danger" onclick="deleteEquivalency(${eq.id})" title="Eliminar">🗑️</button>
                </div>
            </div>
            
            <!-- 🛠️ FORMULARIO DESPLEGABLE INLINE (AHORA CON LA CLASE equiv-edit-form) -->
            <div id="equiv-edit-${eq.id}" class="equiv-edit-form" style="display:none; margin-top:10px; border-top:1px solid var(--border); padding-top:10px; background:white; border-radius:var(--radius); padding:1rem;">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Unidad Medida</label>
                        <select id="edit-equiv-unit-${eq.id}">
                            ${unitOptions}
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Factor</label>
                        <input type="number" step="0.0001" id="edit-equiv-factor-${eq.id}" value="${eq.conversion_factor}">
                    </div>
                    <div class="form-group">
                        <label>Cód. Barras</label>
                        <input type="text" id="edit-equiv-barcode-${eq.id}" value="${eq.barcode || ''}">
                    </div>
                    <div class="form-group">
                        <label>Precio Público</label>
                        <input type="number" step="0.01" id="edit-equiv-retail-${eq.id}" value="${eq.retail_price || 0}">
                    </div>
                    <div class="form-group">
                        <label>Precio Mayor</label>
                        <input type="number" step="0.01" id="edit-equiv-wholesale-${eq.id}" value="${eq.wholesale_price || 0}">
                    </div>
                    <div class="form-group">
                        <label>Precio Crédito</label>
                        <input type="number" step="0.01" id="edit-equiv-credit-${eq.id}" value="${eq.credit_price || 0}">
                    </div>
                </div>
                <div style="display:flex; gap:0.5rem; margin-top:10px; justify-content:flex-end;">
                    <button class="btn btn-secondary" onclick="toggleEquivEdit(${eq.id})">Cancelar</button>
                    <button class="btn btn-primary" onclick="saveEquivEdit(${eq.id})">💾 Guardar Cambios</button>
                </div>
            </div>
        </li>`;
    });
    html += '</ul>';
    container.innerHTML = html;
}

// 🛠️ FUNCIÓN PARA DESPLEGAR Y CARGAR DATOS
function toggleEquivEdit(id) {
    const form = document.getElementById(`equiv-edit-${id}`);
    const li = document.getElementById(`equiv-li-${id}`);
    if (!form) return;
    
    document.querySelectorAll('.equiv-edit-form').forEach(el => {
        if (el.id !== `equiv-edit-${id}`) el.style.display = 'none';
    });

    if (form.style.display === 'none' || form.style.display === '') {
        form.style.display = 'block';
        li.style.borderColor = 'var(--primary)';
    } else {
        form.style.display = 'none';
        li.style.borderColor = 'transparent';
    }
}

// 🛠️ FUNCIÓN PARA GUARDAR CAMBIOS DESDE EL FORMULARIO INLINE
async function saveEquivEdit(id) {
    const productId = document.getElementById('productId').value;
    if (!productId) {
        UI.notify('No se encontró el producto asociado.', 'error');
        return;
    }

    const unitId = parseInt(document.getElementById(`edit-equiv-unit-${id}`).value);
    const factor = parseFloat(document.getElementById(`edit-equiv-factor-${id}`).value);
    const barcode = document.getElementById(`edit-equiv-barcode-${id}`).value || null;
    const retailPrice = parseFloat(document.getElementById(`edit-equiv-retail-${id}`).value) || 0;
    const wholesalePrice = parseFloat(document.getElementById(`edit-equiv-wholesale-${id}`).value) || 0;
    const creditPrice = parseFloat(document.getElementById(`edit-equiv-credit-${id}`).value) || 0;

    if (!unitId || !factor) {
        UI.notify('La Unidad y el Factor son obligatorios.', 'warning');
        return;
    }

    const data = {
        alternative_unit_id: unitId,
        conversion_factor: factor,
        barcode: barcode,
        retail_price: retailPrice,
        wholesale_price: wholesalePrice,
        credit_price: creditPrice
    };

    try {
        const response = await API.put(`api/products/equivalencies/${id}`, data);
        if (response.success) {
            UI.notify('✅ Equivalencia actualizada correctamente.', 'success');
            toggleEquivEdit(id);
            await loadEquivalencies(parseInt(productId));
        }
    } catch (error) {
        UI.notify('❌ Error al guardar los cambios: ' + error.message, 'error');
    }
}

// 🛠️ FUNCIÓN PARA ELIMINAR EQUIVALENCIA
async function deleteEquivalency(id) {
    if (!confirm('¿Estás seguro de eliminar esta equivalencia?')) return;
    try {
        const response = await API.delete(`api/products/equivalencies/${id}`);
        if (response.success) {
            UI.notify('🗑️ Equivalencia eliminada.', 'info');
            await loadEquivalencies(parseInt(document.getElementById('productId').value));
        }
    } catch (error) { /* Error ya manejado por UI */ }
}

// 🛠️ FUNCIÓN PARA RESETEAR EL FORMULARIO
function resetEquivForm() {
    editingEquivId = null;
    document.getElementById('equivUnit').value = '';
    document.getElementById('equivFactor').value = '1';
    document.getElementById('equivBarcode').value = '';
    document.getElementById('equivRetailPrice').value = '0';
    document.getElementById('equivWholesalePrice').value = '0';
    document.getElementById('equivCreditPrice').value = '0';
    const btn = document.getElementById('btnAddEquiv');
    btn.innerHTML = '➕ Agregar';
    btn.style.background = 'var(--primary)';
    btn.disabled = false;
}

// 🛠️ FUNCIÓN PARA CREAR UNA NUEVA EQUIVALENCIA
async function saveEquivalency() {
    const productId = document.getElementById('productId').value;
    if (!productId) {
        UI.notify('Debes guardar el producto primero para agregar equivalencias.', 'warning');
        return;
    }
    const unitId = document.getElementById('equivUnit').value;
    const factor = parseFloat(document.getElementById('equivFactor').value);
    const barcode = document.getElementById('equivBarcode').value || null;
    const retailPrice = parseFloat(document.getElementById('equivRetailPrice').value) || 0;
    const wholesalePrice = parseFloat(document.getElementById('equivWholesalePrice').value) || 0;
    const creditPrice = parseFloat(document.getElementById('equivCreditPrice').value) || 0;

    if (!unitId || !factor) {
        UI.notify('Selecciona una unidad y un factor válido.', 'warning');
        return;
    }

    const data = {
        product_id: parseInt(productId),
        alternative_unit_id: parseInt(unitId),
        conversion_factor: factor,
        barcode: barcode,
        retail_price: retailPrice,
        wholesale_price: wholesalePrice,
        credit_price: creditPrice
    };

    try {
        const response = await API.post('api/products/equivalencies', data);
        if (response.success) {
            UI.notify('✅ Equivalencia agregada correctamente', 'success');
            resetEquivForm();
            await loadEquivalencies(parseInt(productId));
        }
    } catch (error) {
        UI.notify('❌ Error al guardar la equivalencia: ' + error.message, 'error');
    }
}

// --- Lógica para crear nueva Unidad de Medida ---
function openNewUnitModal(target) {
    document.getElementById('newUnitTarget').value = target;
    document.getElementById('newUnitName').value = '';
    document.getElementById('newUnitSunatCode').value = '';
    document.getElementById('newUnitModal').style.display = 'flex';
}

async function saveNewUnit() {
    const name = document.getElementById('newUnitName').value;
    const sunatCode = document.getElementById('newUnitSunatCode').value;
    const target = document.getElementById('newUnitTarget').value;

    if (!name || !sunatCode) {
        UI.notify('Nombre y Código SUNAT son obligatorios.', 'warning');
        return;
    }

    try {
        const response = await API.post('api/unit-measures', {
            name: name,
            sunat_code: sunatCode
        });

        if (response.success) {
            UI.notify('✅ Unidad de medida creada correctamente.', 'success');
            closeModal('newUnitModal');
            await loadUnits();
            
            const newUnitId = response.data.id;
            if (target === 'base') {
                document.getElementById('productUnit').value = newUnitId;
            } else if (target === 'equiv') {
                document.getElementById('equivUnit').value = newUnitId;
            }
        }
    } catch (error) {
        UI.notify('❌ Error al crear la unidad: ' + error.message, 'error');
    }
}

async function saveProduct() {
    const id = document.getElementById('productId').value;
    const data = {
        name: document.getElementById('productName').value,
        sku: document.getElementById('productSku').value,
        barcode: document.getElementById('productBarcode').value,
        category_id: document.getElementById('productCategory').value || null,
        base_unit_id: document.getElementById('productUnit').value,
        product_type: document.getElementById('productType').value,
        status: document.getElementById('productStatus').value,
        prices: {
            purchase_price: parseFloat(document.getElementById('pricePurchase').value) || 0,
            retail_price: parseFloat(document.getElementById('priceRetail').value) || 0,
            wholesale_price: parseFloat(document.getElementById('priceWholesale').value) || 0,
            credit_price: parseFloat(document.getElementById('priceCredit').value) || 0
        }
    };
    try {
        const endpoint = id ? `api/products/${id}` : 'api/products';
        const method = id ? 'put' : 'post';
        const response = await API[method](endpoint, data);
        if (response.success) {
            UI.notify('✅ Producto guardado correctamente', 'success');
            if (id) {
                await loadEquivalencies(parseInt(id));
            }
            closeModal('productModal');
            await loadProducts();
        }
    } catch (error) { 
        UI.notify('❌ Error al guardar el producto: ' + error.message, 'error');
    }
}

async function deleteProduct(id) {
    if (!confirm('¿Estás seguro de eliminar este producto?')) return;
    try {
        const response = await API.delete(`api/products/${id}`);
        if (response.success) {
            UI.notify('✅ Producto eliminado', 'success');
            await loadProducts();
        }
    } catch (error) { 
        UI.notify('❌ Error: ' + error.message, 'error');
    }
}

function closeModal(id) { document.getElementById(id).style.display = 'none'; }