# Web-Redacta

Manejador de contenido en PHP y MySQL. Instalación y uso en [LEEME.md](LEEME.md).

## Publicación automática

Cada `push` a `main` sube los cambios al hosting por FTPS (`.github/workflows/deploy.yml`).

En GitHub, en **Settings → Secrets and variables → Actions**:

| Tipo     | Nombre           | Valor                                  |
|----------|------------------|----------------------------------------|
| Secret   | `FTP_SERVER`     | Servidor FTP                           |
| Secret   | `FTP_USERNAME`   | Usuario FTP                            |
| Secret   | `FTP_PASSWORD`   | Clave FTP                              |
| Variable | `FTP_SERVER_DIR` | Opcional. Carpeta destino, termina en `/`. Por defecto `web-redacta/` |

Para probar sin modificar el servidor: **Actions → Publicar en hosting → Run workflow** con "Solo simular" marcado.

Las claves nunca se guardan en el repositorio.
