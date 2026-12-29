# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/); versionado [SemVer](https://semver.org/lang/es/).

## [Unreleased]

### Corregido
- README: Thunderbird necesita el CNAME `autoconfig` en la zona del cliente y `ServerAlias autoconfig.*` en el sitio;
  no busca la configuración en el dominio del MX.

## [0.1.1] - 2026-12-28

### Corregido
- Solo cuentan los MX de máxima preferencia: un dominio que ha llevado su correo a otro proveedor y conserva un MX
  secundario hacia uno de nuestros servidores ya no recibe nuestra configuración.

## [0.1.0] - 2026-12-28

### Añadido
- Autoconfiguración de Thunderbird (`/mail/config-v1.1.xml` y `/.well-known/autoconfig/...`) con todos los puertos,
  primero TLS directo (IMAP 993, POP3 995, SMTP 465) y después STARTTLS (143, 110, 587).
- Autodiscover de Outlook (XML y JSON) con el puerto preferido de cada protocolo y sin SPA.
- Perfil de configuración para iPhone, iPad y Mac (`/email.mobileconfig?email=...`), con firma opcional, y una página
  con un formulario para descargarlo.
- El servidor de cada dominio se deduce de su MX, por nombre o por IP, sin base de datos ni API de ISPConfig. Los
  dominios cuyo MX no es nuestro reciben un 404.
