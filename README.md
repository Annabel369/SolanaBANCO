# 🏦 BANCO-SOLANA

> Banco educacional completo na **Solana Devnet** — para aprender sobre blockchain, carteiras e sistemas bancários.
> **Sem valor fiscal real. Apenas para fins educacionais.**

![Solana Devnet](https://img.shields.io/badge/Solana-Devnet-9945FF?style=for-the-badge&logo=solana)
![PHP](https://img.shields.io/badge/PHP-8.0+-777BB4?style=for-the-badge&logo=php)
![MariaDB](https://img.shields.io/badge/MariaDB-10.6+-003545?style=for-the-badge&logo=mariadb)
![Docker](https://img.shields.io/badge/Docker-heysolana-2496ED?style=for-the-badge&logo=docker)
![License](https://img.shields.io/badge/License-MIT-14F195?style=for-the-badge)

---

## 📸 Funcionalidades

| Feature | Descrição |
|---|---|
| 🔐 **Cadastro & Login** | Usuário + senha (bcrypt), proteção contra brute force |
| 💳 **Carteira Solana** | Gerada automaticamente no cadastro via Docker `heysolana` |
| 🌱 **Frase Secreta** | Seed phrase de 12 palavras, oculta por padrão |
| 🔑 **Chave Privada** | Exibida com clique, auto-oculta após 30s |
| 💰 **Saldo Real** | Consulta saldo SOL na Devnet em tempo real |
| 📋 **Empréstimos** | Solicitar com valor, prazo e taxa de juros configurável |
| 🧮 **Calculadora** | Calcula total a pagar com juros em tempo real |
| 💸 **Pagamentos** | Pagar empréstimo total ou parcialmente |
| 📊 **Extrato** | Histórico completo de transações com filtros |
| 👑 **Admin** | Gerenciar usuários, empréstimos, bloquear contas |

---

## 🏗️ Arquitetura

```
BANCO-SOLANA/
├── config/
│   └── config.php          # Configurações centrais (DB, Docker, juros)
├── install/
│   └── banco_solana.sql    # Schema completo do banco de dados
├── public/                 # Frontend (usuário)
│   ├── index.php           # Login + Cadastro
│   ├── dashboard.php       # Painel do usuário
│   ├── carteira.php        # Carteira Solana (endereço, seed, privkey)
│   ├── emprestimo.php      # Solicitar empréstimo
│   ├── pagar.php           # Pagar empréstimo
│   ├── historico.php       # Extrato de transações
│   ├── logout.php
│   ├── layout.php          # Template sidebar reutilizável
│   ├── css/
│   │   └── style.css       # Design system dark Solana
│   └── js/
│       └── app.js          # Campos secretos, calculadora, toasts
└── admin/                  # Painel de administração
    ├── index.php           # Dashboard admin
    ├── usuarios.php        # Gerenciar usuários
    └── emprestimos.php     # Gerenciar empréstimos
```

---

## 🔧 Pré-requisitos

| Requisito | Versão Mínima |
|---|---|
| PHP | 8.0+ |
| MariaDB / MySQL | 10.6+ |
| Docker | 20.10+ |
| Apache / Nginx | Qualquer versão recente |
| Docker image `heysolana` | — |
| Volumes: `/home/astral/astralcoin` | — |

---

## 🚀 Instalação

### 1. Clonar o repositório

```bash
git clone https://github.com/seu-usuario/BANCO-SOLANA.git
cd BANCO-SOLANA
```

### 2. Configurar o banco de dados

```bash
# Crie o banco e as tabelas
mysql -u root -p < install/banco_solana.sql
```

### 3. Configurar a aplicação

Edite `config/config.php` com suas credenciais:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'banco_solana');
define('DB_USER', 'root');
define('DB_PASS', 'SUA_SENHA_AQUI');
```

Configure os volumes Docker:

```php
define('DOCKER_WALLET_VOL', '/home/SEU_USER/astralcoin:/solana-token');
define('DOCKER_CONFIG_VOL', '/home/SEU_USER/astralcoin/solana-data:/root/.config/solana');
define('WALLETS_DIR', '/home/SEU_USER/astralcoin/wallets/banco-solana');
```

### 4. Criar pasta de wallets

```bash
mkdir -p /home/astral/astralcoin/wallets/banco-solana
sudo chown www-data:www-data /home/astral/astralcoin/wallets/banco-solana
```

### 5. Configurar Apache / Nginx

**Apache** — adicione em `/etc/apache2/sites-available/banco-solana.conf`:

```apache
<VirtualHost *:80>
    ServerName banco.local
    DocumentRoot /var/www/html/Solana/public
    DirectoryIndex index.php

    <Directory /var/www/html/Solana/public>
        AllowOverride All
        Require all granted
    </Directory>

    Alias /admin /var/www/html/Solana/admin
    <Directory /var/www/html/Solana/admin>
        Require all granted
    </Directory>
</VirtualHost>
```

```bash
sudo a2ensite banco-solana
sudo systemctl reload apache2
```

### 6. Permissões

```bash
sudo chown -R www-data:www-data /var/www/html/Solana/
sudo chmod -R 755 /var/www/html/Solana/
# config.php deve ser mais restrito (nunca público)
sudo chmod 640 /var/www/html/Solana/config/config.php
```

### 7. Sudo para Docker (www-data)

Adicione em `/etc/sudoers.d/www-data-docker`:

```
www-data ALL=(ALL) NOPASSWD: /usr/bin/docker
```

---

## 🔑 Acesso Padrão (Admin)

Após instalar o banco, o admin padrão é criado automaticamente:

| Campo | Valor |
|---|---|
| Usuário | `admin` |
| Senha | `admin123` |

> ⚠️ **Troque a senha imediatamente após o primeiro acesso!**

---

## 🧪 Como Testar

### Obter SOL Devnet (grátis)

```bash
# Via faucet web
https://faucet.solana.com/

# Via CLI (se tiver Solana CLI instalado)
solana airdrop 2 <SEU_ENDERECO> --url devnet
```

### Verificar saldo via CLI

```bash
docker run --rm \
  -v /home/astral/astralcoin:/solana-token \
  -v /home/astral/astralcoin/solana-data:/root/.config/solana \
  heysolana solana balance <ENDERECO>
```

### Explorer Devnet

```
https://explorer.solana.com/?cluster=devnet
```

---

## 📡 API Interna (`consulta.php`)

O sistema reutiliza a API `consulta.php` existente para execução de comandos Docker. A autenticação é via `apikey` gerada com:

```php
$hash   = hash('sha256', 'SUA_SENHA_AQUI', true);      // SHA256 binário
$key    = bin2hex(substr($hash, 0, 8));         // Primeiros 8 bytes em hex
// Resultado: chave de 16 chars hexa
```

---

## 🛡️ Segurança

- ✅ Senhas com **bcrypt** (cost 12)
- ✅ **Prepared statements** em todas as queries
- ✅ Proteção contra **brute force** (bloqueio de IP após 5 tentativas)
- ✅ **Ban automático** de IPs maliciosos (24h)
- ✅ Frase secreta e chave privada **ocultas** na interface
- ✅ Auto-ocultação após **30 segundos**
- ✅ `session_regenerate_id()` no login
- ✅ `htmlspecialchars()` em todos os outputs
- ✅ Configuração sensível fora do DocumentRoot

> ⚠️ **NUNCA use em produção ou com SOL real da mainnet!**

---

## 🔗 Integração com Outros Projetos

Este banco foi projetado para integrar com o ecossistema existente:

| Projeto | Integração |
|---|---|
| **BANCO.js** (Minecraft Bot) | Mesmo banco de dados (`banco`), mesma lógica de empréstimos |
| **PanelCS2** | API key compartilhada (`consulta.php`) |
| **web_sol** | Carteiras na mesma estrutura Docker `heysolana` |

---

## 📚 Sobre o Projeto

Este projeto é parte de um ecossistema de aprendizado sobre:

- 🔗 **Blockchain Solana** — como funcionam carteiras, endereços, seed phrases
- 💻 **PHP + MariaDB** — CRUD, autenticação, sessões
- 🐳 **Docker** — executar Solana CLI em container isolado
- 🏦 **Sistemas bancários** — empréstimos, juros, histórico de transações
- 🔐 **Segurança web** — brute force, bcrypt, sanitização

---

## 📄 Licença

MIT License — Livre para usar e modificar para fins educacionais.

---

## ⚠️ Aviso Legal

> Este software é desenvolvido **exclusivamente para fins educacionais**.
> Utiliza apenas a **Solana Devnet** (rede de testes sem valor real).
> Não possui autorização para operações financeiras reais.
> **Nunca conecte à Solana Mainnet com fundos reais.**

---

Feito com ❤️ para aprender Solana + PHP | [Solana Devnet Faucet](https://faucet.solana.com/) | [Explorer](https://explorer.solana.com/?cluster=devnet)
