# Migrado - Sistema de Flashcards Médicos

Sistema completo de estudos médicos com flashcards inteligentes, repetição espaçada e gamificação.

## 🚀 Características

### 📚 Sistema de Estudo
- **15 disciplinas médicas** pré-configuradas
- **Algoritmo SM-2** para repetição espaçada
- **3 modos de estudo**: Revisão, Novos, Misto
- **Tracking de progresso** detalhado

### 👥 Sistema de Usuários
- **3 níveis**: Estudante (gratuito), Premium, Admin
- **Limite de cards**: 20/mês para estudantes
- **Autenticação segura** com JWT
- **Perfis personalizáveis**

### 🏆 Gamificação
- **Sistema de pontos** e XP
- **Conquistas e badges**
- **Ranking da comunidade**
- **Metas diárias** personalizáveis
- **Sistema de streak**

### 👥 Comunidade
- **Grupos de estudo** por disciplina
- **Chat em tempo real**
- **Compartilhamento de cards**
- **Sistema de seguir usuários**

### 📊 Relatórios
- **Gráficos de performance**
- **Análise temporal**
- **Estatísticas por disciplina**
- **Exportação de dados**

## 🛠️ Tecnologias

### Backend
- **PHP 8+** com PDO
- **MySQL** com tabelas relacionais
- **JWT** para autenticação
- **API RESTful** completa

### Frontend
- **HTML5** semântico
- **CSS3** com variáveis e grid
- **JavaScript ES6+** vanilla
- **Chart.js** para gráficos
- **Lucide Icons** para ícones

### Segurança
- **Prepared statements** contra SQL injection
- **Hash de senhas** com Argon2ID
- **Sanitização** de inputs
- **CORS** configurado

## 📁 Estrutura do Projeto

```
migrado/
├── index.html              # Página principal
├── database.sql            # Script de criação do banco
├── README.md              # Documentação
├── api/                   # APIs PHP
│   ├── config.php         # Configuração e funções globais
│   ├── auth.php           # Autenticação
│   ├── cards.php          # Flashcards
│   ├── study.php          # Sessões de estudo
│   ├── community.php      # Comunidade (a implementar)
│   └── reports.php        # Relatórios (a implementar)
├── css/
│   └── style.css          # Estilos principais
├── js/
│   └── app.js             # JavaScript principal
├── assets/                # Recursos estáticos
└── uploads/               # Uploads de usuários
```

## 🔧 Instalação

### 1. Configurar Banco de Dados
```sql
-- Criar banco
CREATE DATABASE migrado CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Importar estrutura
mysql -u usuario -p migrado < database.sql
```

### 2. Configurar PHP
Editar `api/config.php`:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'migrado');
define('DB_USER', 'seu_usuario');
define('DB_PASS', 'sua_senha');
define('SITE_URL', 'https://seudominio.com');
```

### 3. Configurar Servidor
- **Apache/Nginx** com PHP 8+
- **MySQL 5.7+** ou **MariaDB 10.3+**
- **mod_rewrite** habilitado
- **HTTPS** recomendado

### 4. Permissões
```bash
chmod 755 api/
chmod 777 uploads/
```

## 📊 Banco de Dados

### Tabelas Principais
- `users` - Usuários do sistema
- `disciplines` - 15 disciplinas médicas
- `flashcards` - Cards criados
- `card_progress` - Progresso individual
- `study_sessions` - Sessões de estudo
- `achievements` - Sistema de conquistas
- `user_activities` - Log de atividades
- `study_groups` - Grupos da comunidade

### Algoritmo SM-2
Implementação do algoritmo de repetição espaçada:
- **Ease Factor**: Facilidade do card (1.3 - 2.5)
- **Interval**: Dias até próxima revisão
- **Quality**: Resposta do usuário (0-5)
- **Repetitions**: Número de repetições

## 🎯 Funcionalidades Implementadas

### ✅ Autenticação
- [x] Login/Logout
- [x] Registro de usuários
- [x] Verificação de token
- [x] Perfil de usuário

### ✅ Flashcards
- [x] CRUD completo
- [x] Sistema de likes
- [x] Cards públicos/privados
- [x] Filtros e busca
- [x] Estatísticas

### ✅ Sistema de Estudo
- [x] Algoritmo SM-2
- [x] Sessões de estudo
- [x] Tracking de progresso
- [x] Modos de estudo
- [x] Dashboard completo

### ✅ Interface
- [x] Design responsivo
- [x] Dashboard moderno
- [x] Sistema de notificações
- [x] Navegação intuitiva
- [x] Gráficos interativos

## 🚧 Próximas Implementações

### 📱 Comunidade
- [ ] Chat em tempo real
- [ ] Grupos de estudo
- [ ] Compartilhamento de cards
- [ ] Sistema de seguir

### 📊 Relatórios Avançados
- [ ] Gráficos detalhados
- [ ] Exportação PDF
- [ ] Análise preditiva
- [ ] Comparação com outros usuários

### 🔧 Melhorias
- [ ] PWA (Progressive Web App)
- [ ] Notificações push
- [ ] Modo offline
- [ ] Sincronização multi-dispositivo

## 🎨 Design

O design segue as melhores práticas de UX/UI:
- **Material Design** inspirado
- **Cores consistentes** e acessíveis
- **Tipografia** legível (Inter)
- **Responsivo** para todos dispositivos
- **Animações** suaves e funcionais

## 📈 Performance

### Otimizações Implementadas
- **Lazy loading** de imagens
- **Debounce** em inputs de busca
- **Caching** de dados do usuário
- **Compressão** de assets
- **CDN** para bibliotecas

### Métricas Esperadas
- **First Paint**: < 1.5s
- **Time to Interactive**: < 3s
- **Lighthouse Score**: > 90

## 🔒 Segurança

### Medidas Implementadas
- **SQL Injection**: Prepared statements
- **XSS**: Sanitização de inputs
- **CSRF**: Tokens de validação
- **Senhas**: Hash Argon2ID
- **Sessões**: Cookies seguros

## 📱 Compatibilidade

### Navegadores Suportados
- **Chrome** 80+
- **Firefox** 75+
- **Safari** 13+
- **Edge** 80+

### Dispositivos
- **Desktop**: 1024px+
- **Tablet**: 768px - 1023px
- **Mobile**: 320px - 767px

## 🤝 Contribuição

1. Fork o projeto
2. Crie uma branch (`git checkout -b feature/nova-funcionalidade`)
3. Commit suas mudanças (`git commit -am 'Adiciona nova funcionalidade'`)
4. Push para a branch (`git push origin feature/nova-funcionalidade`)
5. Abra um Pull Request

## 📄 Licença

Este projeto está sob a licença MIT. Veja o arquivo `LICENSE` para mais detalhes.

## 👨‍💻 Autor

Desenvolvido com ❤️ para estudantes de medicina.

---

**Migrado** - Transformando o estudo médico através da tecnologia.

