# sharefotos (Symfony)

Community di fotografia con coach AI. Questo progetto è il porting in
**Symfony 8.2 + PHP 8.4 + Twig + Vite** dell'applicazione originale
Node.js/Fastify (cartella `sharefotos` a fianco).

| Area | Scelta |
|---|---|
| Backend | Symfony 8.2, PHP 8.4 |
| Templating | Twig 3 |
| Frontend | HTML + CSS + Web Components nativi |
| Build | Vite 8 (`assets/` → `public/build`) |
| Database | PostgreSQL 17 (Docker) via Doctrine ORM |
| Test | PHPUnit |

L'inglese dell'interfaccia segue la lingua dell'utente: le URL sono
prefissate con la lingua (`/de/…`, `/en/…`, `/it/…`, …, default `de`).

## Requisiti

- PHP 8.4 con le estensioni `ctype`, `iconv`, `pdo_pgsql`
  (su macOS con MacPorts: `sudo port install php84 php84-postgresql`;
  il binario è `/opt/local/bin/php84`).
- Composer
- Node.js e npm
- Docker (per PostgreSQL 17). In alternativa si può usare SQLite, vedi sotto.

## Avvio rapido

```bash
# 1. Dipendenze
composer install
npm install

# 2. Database PostgreSQL in Docker (servizio "database" di compose.yaml)
docker compose up -d database

# 3. Schema del database
php bin/console doctrine:migrations:migrate --no-interaction

# 4. Dati demo: utenti, foto e contenuti social
php bin/console app:seed-fake

# 5. Asset frontend (Vite). Senza questo passaggio la pagina non ha CSS/JS.
npm run build

# 6. Server di sviluppo su http://127.0.0.1:8000
symfony serve
#   oppure, senza Symfony CLI:
#   php -S 127.0.0.1:8000 -t public
```

La configurazione (`DATABASE_URL`, `APP_SECRET`, …) è già in `.env` e
`.env.local`. Per lavorare **senza Docker** commenta la `DATABASE_URL`
PostgreSQL e usa quella SQLite in `.env.local`:

```dotenv
DATABASE_URL="sqlite:///%kernel.project_dir%/var/sharefotos.db"
```

Nota: su questa macchina `php` deve essere la 8.4; se il `php` di default è
diverso usa il percorso completo, es. `/opt/local/bin/php84 bin/console …`.

## Account demo

Il comando `app:seed-fake` (ri)crea i dati demo e stampa le credenziali a
fine esecuzione. **La password è la stessa per tutti gli account:
`fotoshare123`.** L'accesso si fa con l'**email**.

| Account | Email | Password | Ruolo | Piano |
|---|---|---|---|---|
| Admin | `admin@fotoshare.app` | `fotoshare123` | ADMIN | PRO |
| Demo (utente free) | `demo@fotoshare.app` | `fotoshare123` | USER | FREE |
| Autore | `lenahfm@example.com` | `fotoshare123` | USER | FREE |

(Ulteriori autori generati usano `username@example.com`, es.
`giuliastreet@example.com`, sempre con password `fotoshare123`.)

`app:seed-fake` **svuota** le tabelle applicative prima di ripopolarle: non
eseguirlo su un database con dati da conservare.

## Comandi utili

| Comando | Cosa fa |
|---|---|
| `npm run dev` | Vite in watch (ricompila gli asset a ogni modifica) |
| `npm run build` | Build di produzione degli asset in `public/build` |
| `php bin/console cache:clear` | Svuota la cache (necessario dopo modifiche a config/PHP) |
| `php bin/console app:seed-fake` | Rigenera i dati demo |
| `php bin/console doctrine:migrations:migrate` | Applica le migrazioni |
| `php bin/console lint:twig templates/` | Controlla i template Twig |
| `php bin/console lint:yaml config/` | Controlla i file di configurazione |
| `php bin/console lint:container` | Controlla il container dei servizi |
| `php bin/phpunit` | Esegue i test |
| `vendor/bin/php-cs-fixer fix` | Applica lo stile di codice |
| `vendor/bin/phpstan analyse` | Analisi statica |

## Asset frontend

Gli asset sono compilati da Vite: i template caricano il manifest in
`public/build`. Dopo **qualsiasi modifica** a `assets/**` (CSS, TypeScript,
Web Components) serve `npm run build` (o `npm run dev` in watch), altrimenti
le modifiche non compaiono. Le modifiche a Twig e PHP richiedono invece
`php bin/console cache:clear`.

## Struttura

```
assets/          CSS, TypeScript, Web Components (sorgenti Vite)
  styles/app.css stile dell'app
  components/    Web Components (post, chat, map, tema, …)
  lightbox.ts    visore foto
src/
  Controller/    controller (area app in Controller/App)
  Service/       logica di business
  Entity/        entità Doctrine
  Command/       comandi console (app:seed-fake, …)
templates/       Twig (layout/, page/)
translations/    cataloghi lingua (messages.<lang>.yaml)
public/          front controller (index.php) e build degli asset
```
