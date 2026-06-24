/**
 * Auth Manager - Gestión de autenticación con Bearer Token
 */
const Auth = {
    USER_KEY: 'erp_tumi_user',
    TOKEN_KEY: 'erp_tumi_bearer',
    
    setSession(responseData) {
        if (responseData.token) {
            localStorage.setItem(this.TOKEN_KEY, responseData.token);
        }
        if (responseData.user) {
            localStorage.setItem(this.USER_KEY, JSON.stringify(responseData.user));
        }
    },
    
    getToken() {
        return localStorage.getItem(this.TOKEN_KEY);
    },
    
    getUser() {
        const data = localStorage.getItem(this.USER_KEY);
        const user = data ? JSON.parse(data) : null;
        // Si existe un usuario y hay un company_id guardado manualmente, lo sobrescribimos
        if (user) {
            const storedCompanyId = localStorage.getItem('erp_tumi_selected_company');
            if (storedCompanyId) {
                user.company_id = parseInt(storedCompanyId);
            }
        }
        return user;
    },
    
    clearSession() {
        localStorage.removeItem(this.TOKEN_KEY);
        localStorage.removeItem(this.USER_KEY);
    },
    
    isAuthenticated() {
        return this.getToken() !== null && this.getUser() !== null;
    },
    
    requireAuth() {
        if (!this.isAuthenticated()) {
            window.location.href = 'index.html';
            return false;
        }
        return true;
    },
    
    async logout() {
        try {
            await API.post('api/auth/logout');
        } catch (error) {
            console.error('Logout error:', error);
        } finally {
            this.clearSession();
            window.location.href = 'index.html';
        }
    },
    
    updateUserInfo() {
        const user = this.getUser();
        if (!user) return;
        
        const userName = document.getElementById('userName');
        const userRole = document.getElementById('userRole');
        
        if (userName) userName.textContent = user.name || 'Usuario';
        if (userRole) userRole.textContent = user.role_name || 'Rol';
    }
};

document.addEventListener('DOMContentLoaded', () => {
    const logoutBtn = document.getElementById('logoutBtn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => Auth.logout());
    }
    Auth.updateUserInfo();
});