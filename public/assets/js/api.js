/**
 * API Client - Cliente HTTP Profesional para ERP TUMI
 * Versión robusta con soporte para Bearer Token, FormData y enrutamiento seguro
 */
const API = {
    config: {
        baseURL: '/erp_db/public/',
        tokenKey: 'erp_tumi_bearer'
    },

    getHeaders(isMultipart = false) {
        const token = localStorage.getItem(this.config.tokenKey);
        const headers = {
            'Accept': 'application/json'
        };
        if (token) {
            headers['Authorization'] = 'Bearer ' + token;
        }
        if (!isMultipart) {
            headers['Content-Type'] = 'application/json';
        }
        return headers;
    },

    async request(method, endpoint, data = null) {
        let url = this.config.baseURL + endpoint;
        
        if (url.includes('?')) {
            const parts = url.split('?');
            url = parts[0].endsWith('/') ? parts[0] : parts[0] + '/';
            url += '?' + parts[1];
        } else if (!url.startsWith('http://') && !url.startsWith('https://')) {
            if (!url.endsWith('/')) {
                url += '/';
            }
        }

        const isMultipart = data instanceof FormData;

        const options = {
            method: method,
            headers: this.getHeaders(isMultipart),
            credentials: 'omit'
        };

        if (data && (method === 'POST' || method === 'PUT' || method === 'PATCH')) {
            if (isMultipart) {
                options.body = data;
            } else {
                options.body = JSON.stringify(data);
            }
        }

        try {
            const response = await fetch(url, options);
            
            let result = {};
            const contentType = response.headers.get('content-type');
            if (contentType && contentType.includes('application/json')) {
                result = await response.json();
            } else {
                const textError = await response.text();
                throw new Error(`El servidor devolvió HTML (${response.status}) en lugar de JSON. Verifica tu .htaccess y la configuración de Apache.`);
            }

            if (!response.ok) {
                throw new Error(result.message || `Error ${response.status}`);
            }
            return result;

        } catch (error) {
            if (error.message.includes('Failed to fetch')) {
                if (typeof UI !== 'undefined' && UI.notify) {
                    UI.notify('❌ Error de conexión: No se pudo contactar con el servidor. Asegúrate de que XAMPP esté encendido.', 'error');
                }
                console.error('Network Error:', error);
                throw error;
            }

            if (error.message.includes('Token inválido') || error.message.includes('401')) {
                if (typeof Auth !== 'undefined' && Auth.clearSession) {
                    Auth.clearSession();
                }
                window.location.href = 'index.html';
                throw error;
            }

            if (error.message.includes('Unexpected token') || error.message.includes('devolvió HTML')) {
                if (typeof UI !== 'undefined' && UI.notify) {
                    UI.notify('❌ Error de enrutamiento (Apache): El servidor devolvió HTML en lugar de JSON. Verifica que tu archivo .htaccess esté bien configurado y que Apache tenga AllowOverride All.', 'error');
                }
            } else {
                if (typeof UI !== 'undefined' && UI.notify) {
                    UI.notify('❌ ' + error.message, 'error');
                }
            }
            
            console.error('API Error:', error);
            throw error;
        }
    },

    get(endpoint) { 
        return this.request('GET', endpoint); 
    },
    post(endpoint, data) { 
        return this.request('POST', endpoint, data); 
    },
    put(endpoint, data) { 
        return this.request('PUT', endpoint, data); 
    },
    delete(endpoint) { 
        return this.request('DELETE', endpoint); 
    }
};