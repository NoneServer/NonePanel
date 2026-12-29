---
title: Services and components
section: Server
order: 90
routes: services.index, services.components
summary: Starting/stopping server services, start at boot, logs; installing optional components.
---
## Services

The state of the server's services. Only services NonePanel knows can be managed; the list refreshes every 15 seconds. **Also show ones not installed** shows the full list.

Each service shows its state (**running**, **starting**, **stopping**, **reloading**, **stopped**, **failed**), how long it has been running and whether it starts at boot. The warning "This service won't start automatically when the server restarts" means **doesn't start at boot**.

| Button | What it does |
|---|---|
| Restart | The service closes and opens briefly; open connections are cut. |
| Reload | Re-reads the configuration without cutting connections (services that support it). |
| Stop | The service stops; sites or jobs depending on it don't work. |
| Start | Starts the service. |
| Start at boot / Don't start at boot | Whether the service starts automatically every time the server boots. |
| Logs | The service's latest log lines. |

- When the web server (nginx), PHP-FPM or NoneCore is restarted, the action runs in the background; a status strip appears on the row and the result is reported once the service is back. The panel may lose its connection for a few seconds, then reconnects by itself.
- Before nginx is restarted its configuration is tested; if it is broken nothing is done and the error is shown.
- Stopping **SSH** or disabling it at boot asks for a two-factor code; you may lose remote access to the server.
- Services the panel runs on (locked) can't be stopped.

**Accounts' PHP services:** every account has its own PHP-FPM service; the number running is shown. Ones not running are listed and can be repaired from the [Consistency check](tutarlilik).

**Accounts in Apache mode** are listed as "Apache (account name)" and can only be restarted ([Apache mode](apache)).

## Components

Install or remove optional software on the server. Installation runs in the background; you can leave the page. Only one package job runs at a time (including PHP and system updates).

| Group | Component | For |
|---|---|---|
| Server software | FTP server (Pure-FTPd) | Customers' FTP accounts ([FTP](ftp)). |
| | Apache compatibility mode (httpd) | Sites that need `.htaccess` ([Apache mode](apache)). |
| | PostgreSQL | [PostgreSQL](postgresql) databases. |
| Security | ClamAV virus scanner | Signature scanning in the [Virus scan](zararli-yazilim). |
| | Web application firewall (ModSecurity + OWASP CRS) | [WAF](waf). Installed from the WAF page. |
| | Bubblewrap | The cage for the web terminal and scheduled tasks (comes with the panel). |
| Tools | Extra Python versions (3.13, 3.14) | [Python applications](python-uygulamalari). |
| | ImageMagick | Image processing (for the PHP imagick extension). |
| | FFmpeg (limited, EPEL) | Video and audio conversion, thumbnail extraction (ffmpeg, ffprobe). From the official EPEL repository; because of patents it cannot read or produce H.264/H.265 video (most MP4 files); VP9, AV1, Opus and MP3 work. |
| | FFmpeg (full, RPM Fusion) | Every format (including H.264, H.265, AAC). Installing adds the RPM Fusion "free" repository (third party, GPG-signed packages); if the limited version is installed it is replaced, and removing it also removes the repository. Only one of the two can be installed. |
| | WP-CLI | WordPress command line tool (in the terminal and scheduled tasks). |
| | Composer, Git, Node.js | Come with the panel. |

Each component shows its state (**installed**, **not installed**, **bundled**, **installing**, **removing**) and, where relevant, **Settings**, **Update**, **Remove**, **Install** buttons.

**Remove**: the service is stopped and the packages removed. Configuration and data files are not deleted; reinstalling continues where it left off. If the last job failed, the details are in [Logs](gunlukler).
