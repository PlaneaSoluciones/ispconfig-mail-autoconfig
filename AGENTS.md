# AGENTS.md

## Qué es esto
Autoconfiguración de clientes de correo (Thunderbird, Outlook y perfiles de Apple) para varios servidores de correo,
como una flota de servidores ISPConfig independientes: el servidor de cada dominio sale de su MX. Repositorio **público**:
nada propio de Planea en el código ni en los ejemplos (IPs, dominios de clientes); eso va en `config.php` (gitignored).

## Comandos

```bash
composer install
composer check                                      # phpcs, phpstan (max) y phpunit
php -S 127.0.0.1:8765 -t public public/index.php    # local, con un config.php en la raíz (DNS real)
curl "http://127.0.0.1:8765/mail/config-v1.1.xml?emailaddress=info@dominio.tld"
```

En `code-agent` no hay `unzip`: `composer install` falla con «The zip extension and unzip/7z commands are both
missing». Basta un `unzip` de una línea en Python delante en el `PATH` (no se instala nada).

## Despliegue
El despliegue de Planea (servidor, sitio, `config.php` y verificación) se documenta en BookStack, no aquí: el repositorio
es público. Pendientes del despliegue: BookStack 570.

## Arquitectura
- `public/index.php`: front controller; busca `src/` y `config.php` en `MAIL_AUTOCONFIG_HOME`,
  `../private/ispconfig-mail-autoconfig/` (estructura de un sitio de ISPConfig) o `../` (repositorio).
- `src/`: sin Composer en ejecución (`bootstrap.php` los carga en orden). `MxResolver` (MX → servidor, por nombre o por
  IP), `Renderer` (los tres formatos, siempre con XMLWriter), `App` (rutas: lo que no es una ruta de descubrimiento da
  404), `ProfileSigner` (firma opcional del perfil de Apple).
- Outlook: un solo endpoint por protocolo (el primero) y `SPA off` (SPA es NTLM; Dovecot y Postfix no lo ofrecen: con
  `on`, Outlook pide la contraseña en bucle).
- El cuerpo de Autodiscover se lee sin red ni entidades y se rechaza si trae DOCTYPE (XXE).
- `phpstan` analiza `src` y `public` a nivel max; los tests no (los cubre phpunit).

## Workflows
- `pr-title-lint.yml`, `secret-scan.yml`, `lint-php.yml` (sintaxis 8.2–8.6, phpcs, phpstan, phpunit).
- `release-php.yml`: al pushear `vX.Y.Z` comprueba que coincide con `App::VERSION` y publica el zip en la Release.

## Releases
Versión en `App::VERSION` (`src/App.php`) + `CHANGELOG.md` → PR → merge → tag `vX.Y.Z` en `main`.

## Pendientes
- Firma del perfil de Apple en producción: sin decidir cómo dar al usuario de PHP acceso al certificado sin exponer la
  clave privada de root (el código ya la admite: `sign_cert`/`sign_key`).
