# Impresionys

Aplicación Laravel para generar documentos e impresiones.

## Conversión de documentos a PDF

La generación de PDF usa LibreOffice Writer en Linux, macOS y Windows. Instale LibreOffice en el sistema donde se ejecuta PHP. Si `soffice` no está en el `PATH`, configure `LIBREOFFICE_BINARY` con la ruta al ejecutable (`soffice.exe` en Windows).

## LDAP y SQL Server

Las cuentas se validan contra LDAP y se guardan localmente en la base indicada por `DB_CONNECTION`; los datos de subsidios se consultan en SQL Server mediante `DB_HOST_SECOND`, `DB_DATABASE_SECOND`, `DB_USERNAME_SECOND` y `DB_PASSWORD_SECOND`. `LDAP_USER_FORMAT` acepta `{username}@dominio`, `%s@dominio` o un sufijo como `@dominio`.

SQL Server usa cifrado y valida el certificado de forma predeterminada. Se recomienda confiar en la CA del certificado y conectar usando el nombre DNS incluido en el certificado. Solo para un servidor interno con certificado autofirmado se puede configurar `DB_TRUST_SERVER_CERTIFICATE=yes`; esto cifra la conexión, pero omite la validación de identidad del servidor.

## Usuarios y permisos

LDAP valida la contraseña, pero no asigna permisos. Al iniciar sesión por primera vez, la aplicación crea el usuario local sin roles. La migración crea los roles `FONAVIS`, `VYA RENDA`, `CHE TAPYI`, `SEMBRANDO`, `AMA` y `SAN FRANCISCO`; un administrador puede asignarlos al usuario desde `/admin/user`. La generación masiva acepta el rol del programa correspondiente o `admin`.

Para habilitar el primer administrador, primero inicia sesión una vez con su cuenta LDAP y luego ejecuta el comando dentro del contenedor. Este comando asigna el rol `admin` y establece una contraseña local para `/admin`; úsalo solo con una cuenta autorizada:

```bash
docker compose --env-file .env.docker exec app php artisan admin:create <usuario>
```

El comando solicita la contraseña local de forma interactiva. Después, entra en `/admin` y asigna los roles de programa a los usuarios desde la administración de usuarios. Las tablas de permisos de Spatie no sustituyen esos roles: la aplicación comprueba los nombres de rol indicados arriba.

## Docker

1. Cree la configuración local y cambie las credenciales de ejemplo:

   ```bash
   cp .env.docker.example .env.docker
   ```

2. Complete las credenciales externas de SQL Server y LDAP en `.env.docker`. Configure `APP_URL` con el origen accesible de la aplicación, incluyendo el esquema y el puerto (por ejemplo, `http://servidor:8080`); Backpack usa esta URL para servir sus estilos y scripts. Use `LDAP_USER_FORMAT` para el formato de usuario que exige el directorio. La primera ejecución ejecuta las migraciones locales (`RUN_MIGRATIONS=true`); el contenedor crea el enlace público de almacenamiento y la imagen instala LibreOffice Writer.

3. Construya e inicie los contenedores:

   ```bash
   docker compose --env-file .env.docker up -d --build
   ```

4. Abra `http://localhost:8080`.

Compose crea PostgreSQL y persiste sus datos en un volumen. SQL Server y LDAP deben ser accesibles desde el contenedor; en Docker Desktop use `host.docker.internal` y en Linux el valor predeterminado lo resuelve mediante `host-gateway`.
