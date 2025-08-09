/**
 * Migrado - Sistema de Flashcards Médicos
 * JavaScript Principal da Aplicação
 */

// Configuração global
const CONFIG = {
    API_BASE: './api/',
    STORAGE_KEY: 'migrado_token',
    USER_KEY: 'migrado_user'
};

// Estado global da aplicação
const AppState = {
    user: null,
    token: null,
    currentView: 'dashboard',
    studySession: null,
    isLoading: false
};

// Utilitários
const Utils = {
    // Fazer requisições HTTP
    async request(endpoint, options = {}) {
        const url = CONFIG.API_BASE + endpoint;
        const defaultOptions = {
            headers: {
                'Content-Type': 'application/json',
                'Authorization': AppState.token ? `Bearer ${AppState.token}` : ''
            }
        };

        const config = { ...defaultOptions, ...options };
        
        if (config.body && typeof config.body === 'object') {
            config.body = JSON.stringify(config.body);
        }

        try {
            const response = await fetch(url, config);
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.error || 'Erro na requisição');
            }

            return data;
        } catch (error) {
            console.error('Erro na requisição:', error);
            throw error;
        }
    },

    // Salvar no localStorage
    saveToStorage(key, value) {
        try {
            localStorage.setItem(key, JSON.stringify(value));
        } catch (error) {
            console.error('Erro ao salvar no localStorage:', error);
        }
    },

    // Carregar do localStorage
    loadFromStorage(key) {
        try {
            const item = localStorage.getItem(key);
            return item ? JSON.parse(item) : null;
        } catch (error) {
            console.error('Erro ao carregar do localStorage:', error);
            return null;
        }
    },

    // Remover do localStorage
    removeFromStorage(key) {
        try {
            localStorage.removeItem(key);
        } catch (error) {
            console.error('Erro ao remover do localStorage:', error);
        }
    },

    // Formatar tempo
    formatTime(seconds) {
        const hours = Math.floor(seconds / 3600);
        const minutes = Math.floor((seconds % 3600) / 60);
        const secs = seconds % 60;

        if (hours > 0) {
            return `${hours}h ${minutes}m`;
        } else if (minutes > 0) {
            return `${minutes}m ${secs}s`;
        } else {
            return `${secs}s`;
        }
    },

    // Formatar data
    formatDate(dateString) {
        const date = new Date(dateString);
        const now = new Date();
        const diffTime = Math.abs(now - date);
        const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

        if (diffDays === 1) {
            return 'Hoje';
        } else if (diffDays === 2) {
            return 'Ontem';
        } else if (diffDays <= 7) {
            return `${diffDays - 1} dias atrás`;
        } else {
            return date.toLocaleDateString('pt-BR');
        }
    },

    // Debounce para inputs
    debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }
};

// Sistema de notificações Toast
const Toast = {
    show(message, type = 'info', duration = 5000) {
        const container = document.getElementById('toast-container');
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;

        const icons = {
            success: 'check-circle',
            error: 'x-circle',
            warning: 'alert-triangle',
            info: 'info'
        };

        toast.innerHTML = `
            <div class="toast-content">
                <div class="toast-icon">
                    <i data-lucide="${icons[type] || 'info'}"></i>
                </div>
                <div class="toast-message">
                    <div class="toast-description">${message}</div>
                </div>
            </div>
        `;

        container.appendChild(toast);
        lucide.createIcons();

        // Auto remove
        setTimeout(() => {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, duration);

        // Click to remove
        toast.addEventListener('click', () => {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        });
    },

    success(message) {
        this.show(message, 'success');
    },

    error(message) {
        this.show(message, 'error');
    },

    warning(message) {
        this.show(message, 'warning');
    },

    info(message) {
        this.show(message, 'info');
    }
};

// Sistema de Loading
const Loading = {
    show() {
        document.getElementById('loading').style.display = 'flex';
        AppState.isLoading = true;
    },

    hide() {
        document.getElementById('loading').style.display = 'none';
        AppState.isLoading = false;
    }
};

// Autenticação
const Auth = {
    async login(email, password) {
        try {
            Loading.show();
            
            const response = await Utils.request('auth.php?action=login', {
                method: 'POST',
                body: { email, password }
            });

            if (response.success) {
                AppState.token = response.data.token;
                AppState.user = response.data.user;
                
                Utils.saveToStorage(CONFIG.STORAGE_KEY, AppState.token);
                Utils.saveToStorage(CONFIG.USER_KEY, AppState.user);
                
                this.showApp();
                Toast.success('Login realizado com sucesso!');
                
                // Carregar dados do dashboard
                await Dashboard.loadData();
            }
        } catch (error) {
            Toast.error(error.message || 'Erro ao fazer login');
        } finally {
            Loading.hide();
        }
    },

    async register(userData) {
        try {
            Loading.show();
            
            const response = await Utils.request('auth.php?action=register', {
                method: 'POST',
                body: userData
            });

            if (response.success) {
                AppState.token = response.data.token;
                AppState.user = response.data.user;
                
                Utils.saveToStorage(CONFIG.STORAGE_KEY, AppState.token);
                Utils.saveToStorage(CONFIG.USER_KEY, AppState.user);
                
                this.showApp();
                Toast.success('Conta criada com sucesso!');
                
                // Carregar dados do dashboard
                await Dashboard.loadData();
            }
        } catch (error) {
            Toast.error(error.message || 'Erro ao criar conta');
        } finally {
            Loading.hide();
        }
    },

    async logout() {
        try {
            if (AppState.token) {
                await Utils.request('auth.php?action=logout', {
                    method: 'POST'
                });
            }
        } catch (error) {
            console.error('Erro ao fazer logout:', error);
        } finally {
            AppState.token = null;
            AppState.user = null;
            
            Utils.removeFromStorage(CONFIG.STORAGE_KEY);
            Utils.removeFromStorage(CONFIG.USER_KEY);
            
            this.showAuth();
            Toast.info('Logout realizado com sucesso');
        }
    },

    async checkAuth() {
        const token = Utils.loadFromStorage(CONFIG.STORAGE_KEY);
        const user = Utils.loadFromStorage(CONFIG.USER_KEY);

        if (token && user) {
            AppState.token = token;
            AppState.user = user;

            try {
                // Verificar se token ainda é válido
                const response = await Utils.request('auth.php?action=check');
                if (response.success) {
                    this.showApp();
                    await Dashboard.loadData();
                    return true;
                }
            } catch (error) {
                console.error('Token inválido:', error);
            }
        }

        this.showAuth();
        return false;
    },

    showAuth() {
        document.getElementById('auth-container').style.display = 'flex';
        document.getElementById('app-container').style.display = 'none';
    },

    showApp() {
        document.getElementById('auth-container').style.display = 'none';
        document.getElementById('app-container').style.display = 'flex';
        
        // Atualizar informações do usuário na interface
        this.updateUserInfo();
    },

    updateUserInfo() {
        if (AppState.user) {
            const userName = AppState.user.name || 'Usuário';
            const userInitial = userName.charAt(0).toUpperCase();
            
            document.getElementById('user-name').textContent = userName;
            document.getElementById('user-avatar-text').textContent = userInitial;
            document.getElementById('dashboard-user-name').textContent = userName;
        }
    }
};

// Dashboard
const Dashboard = {
    async loadData() {
        try {
            const response = await Utils.request('study.php?action=dashboard');
            
            if (response.success) {
                this.updateStats(response.data);
                this.updateActivities(response.data.recent_activities);
                this.updateProgressChart(response.data.weekly_progress);
            }
        } catch (error) {
            console.error('Erro ao carregar dados do dashboard:', error);
            Toast.error('Erro ao carregar dados do dashboard');
        }
    },

    updateStats(data) {
        const stats = data.user_stats;
        
        // Cards estudados
        document.getElementById('stat-cards-studied').textContent = 
            stats.total_cards_studied || 0;
        
        // Sequência
        const streak = stats.current_streak || 0;
        document.getElementById('stat-streak').textContent = 
            streak > 0 ? `${streak} dias` : '0 dias';
        
        // Precisão
        document.getElementById('stat-accuracy').textContent = 
            `${data.accuracy || 0}%`;
        
        // Meta diária
        const dailyProgress = `${stats.cards_studied_today || 0}/${stats.daily_goal || 20}`;
        document.getElementById('stat-daily-goal').textContent = dailyProgress;
    },

    updateActivities(activities) {
        const container = document.getElementById('recent-activities');
        
        if (!activities || activities.length === 0) {
            container.innerHTML = '<p class="text-center text-secondary">Nenhuma atividade recente</p>';
            return;
        }

        const activityTypes = {
            'login': { dot: 'study', text: 'Login' },
            'card_created': { dot: 'card', text: 'Card criado' },
            'card_studied': { dot: 'study', text: 'Estudo' },
            'achievement_earned': { dot: 'achievement', text: 'Conquista' },
            'group_joined': { dot: 'social', text: 'Grupo' },
            'message_sent': { dot: 'social', text: 'Mensagem' }
        };

        container.innerHTML = activities.map(activity => {
            const type = activityTypes[activity.activity_type] || { dot: 'study', text: 'Atividade' };
            return `
                <div class="activity-item">
                    <div class="activity-dot ${type.dot}"></div>
                    <div class="activity-content">
                        <div class="activity-description">${activity.description}</div>
                        <div class="activity-time">${Utils.formatDate(activity.created_at)}</div>
                    </div>
                </div>
            `;
        }).join('');
    },

    updateProgressChart(weeklyData) {
        const ctx = document.getElementById('progressChart');
        if (!ctx) return;

        // Preparar dados para o gráfico
        const labels = [];
        const cardsData = [];
        const pointsData = [];

        // Últimos 7 dias
        for (let i = 6; i >= 0; i--) {
            const date = new Date();
            date.setDate(date.getDate() - i);
            const dateStr = date.toISOString().split('T')[0];
            
            labels.push(date.toLocaleDateString('pt-BR', { weekday: 'short' }));
            
            const dayData = weeklyData.find(d => d.date === dateStr);
            cardsData.push(dayData ? dayData.cards : 0);
            pointsData.push(dayData ? dayData.points : 0);
        }

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Cards Estudados',
                    data: cardsData,
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: '#e2e8f0'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    }
};

// Navegação
const Navigation = {
    init() {
        // Event listeners para tabs de navegação
        document.querySelectorAll('.nav-tab').forEach(tab => {
            tab.addEventListener('click', (e) => {
                const view = e.currentTarget.dataset.view;
                this.showView(view);
            });
        });

        // Event listeners para tabs de autenticação
        document.querySelectorAll('.auth-tab').forEach(tab => {
            tab.addEventListener('click', (e) => {
                const tabName = e.currentTarget.dataset.tab;
                this.showAuthTab(tabName);
            });
        });
    },

    showView(viewName, subView = null) {
        // Atualizar estado
        AppState.currentView = viewName;

        // Atualizar tabs ativas
        document.querySelectorAll('.nav-tab').forEach(tab => {
            tab.classList.remove('active');
        });
        document.querySelector(`[data-view="${viewName}"]`).classList.add('active');

        // Mostrar view
        document.querySelectorAll('.view').forEach(view => {
            view.classList.remove('active');
        });
        document.getElementById(`${viewName}-view`).classList.add('active');

        // Carregar conteúdo específico da view
        switch (viewName) {
            case 'dashboard':
                Dashboard.loadData();
                break;
            case 'study':
                Study.loadDisciplines();
                break;
            case 'cards':
                Cards.loadMyCards();
                break;
            case 'community':
                Community.loadGroups();
                break;
            case 'reports':
                Reports.loadStats();
                break;
        }
    },

    showAuthTab(tabName) {
        // Atualizar tabs ativas
        document.querySelectorAll('.auth-tab').forEach(tab => {
            tab.classList.remove('active');
        });
        document.querySelector(`[data-tab="${tabName}"]`).classList.add('active');

        // Mostrar form
        document.querySelectorAll('.auth-form').forEach(form => {
            form.classList.remove('active');
        });
        document.getElementById(`${tabName}-form`).classList.add('active');
    }
};

// Formulários
const Forms = {
    init() {
        // Login form
        document.getElementById('loginForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const formData = new FormData(e.target);
            const email = formData.get('email');
            const password = formData.get('password');
            
            await Auth.login(email, password);
        });

        // Register form
        document.getElementById('registerForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const formData = new FormData(e.target);
            const userData = {
                name: formData.get('name'),
                email: formData.get('email'),
                password: formData.get('password'),
                university: formData.get('university')
            };
            
            await Auth.register(userData);
        });

        // Debug de inputs (para resolver problema de digitação)
        this.setupInputDebug();
    },

    setupInputDebug() {
        const loginEmail = document.getElementById('login-email');
        const loginPassword = document.getElementById('login-password');
        
        if (loginEmail) {
            loginEmail.addEventListener('input', (e) => {
                document.getElementById('login-email-debug').textContent = e.target.value;
            });
        }
        
        if (loginPassword) {
            loginPassword.addEventListener('input', (e) => {
                document.getElementById('login-password-debug').textContent = e.target.value;
            });
        }
    }
};

// Módulos de funcionalidades (placeholders para implementação futura)
const Study = {
    async loadDisciplines() {
        // TODO: Implementar carregamento de disciplinas
        console.log('Carregando disciplinas...');
    }
};

const Cards = {
    async loadMyCards() {
        // TODO: Implementar carregamento de cards
        console.log('Carregando meus cards...');
    }
};

const Community = {
    async loadGroups() {
        // TODO: Implementar carregamento de grupos
        console.log('Carregando grupos...');
    }
};

const Reports = {
    async loadStats() {
        // TODO: Implementar carregamento de estatísticas
        console.log('Carregando relatórios...');
    }
};

// Funções globais
window.logout = Auth.logout.bind(Auth);
window.showView = Navigation.showView.bind(Navigation);

// Aplicação principal
const App = {
    async init() {
        console.log('Inicializando Migrado...');
        
        // Inicializar módulos
        Navigation.init();
        Forms.init();
        
        // Verificar autenticação
        const isAuthenticated = await Auth.checkAuth();
        
        if (!isAuthenticated) {
            Loading.hide();
        }
        
        console.log('Migrado inicializado com sucesso!');
    }
};

// Exportar para uso global
window.App = App;

