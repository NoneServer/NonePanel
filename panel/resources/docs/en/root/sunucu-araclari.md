---
title: Server tools
section: Server
order: 94
routes: server.tools
summary: Running processes with confirmed stopping, listening ports and their owners, hardware details, 30-day traffic.
---
**Server operations → Server tools** has four tabs. Only admins can see it.

## Processes

The processes running on the server, sorted by CPU or memory use; with **Live** on, the list refreshes every 5 seconds. Kernel threads are not listed. The search box looks in the command, user and process ID.

Each row shows the process ID (PID), user, CPU percent, memory, how long it has been running and the command.

**Stop** opens a confirmation window:

- **Ask it to exit (SIGTERM):** the process cleans up and exits on its own. The recommended way.
- **Force stop (SIGKILL):** the process is stopped immediately; for processes that don't respond.
- Processes owned by root and force stopping ask for a **two-factor code**.
- If the process ID has moved to another process while the window was open, nothing is done (a "refresh the list" warning appears).

Processes with a **lock icon** can't be stopped here: kernel processes, systemd, NoneCore, the SSH listener, the panel's own processes and core system services (journald, firewalld, chronyd…). Manage services on the [Services](servisler) page. If you stop a process that belongs to a service, systemd may start it again.

## Ports

Every TCP and UDP port the server listens on: the address, whether it is **local only** or **open to outside**, which process is listening and its user. The firewall state and the allowed services/ports are shown at the top. A port "open to outside" is reachable from the internet only if the [Firewall](guvenlik-duvari) allows it too.

## Hardware

- **CPU:** model, sockets / cores / threads, speed, cache, notable features (AES, AVX2…). On a virtual machine a "virtual machine" tag appears.
- **Memory and system:** total memory, swap, vendor/model, motherboard and BIOS.
- **Disks:** each physical or virtual disk with its type (NVMe, SSD, HDD, virtual disk) and size. On virtual servers the type is what the provider reports.
- **Network cards:** name, MAC address, driver, link state and speed.

## Traffic

Incoming and outgoing traffic on the main network interface for the last 30 days: totals at the top, a daily chart below (hover a day to see its values) and **Show as table**. Values are calculated from the 2-hour averages of [Monitoring](izleme), so they may not match your provider's bill exactly.
