@echo off
rem Klik dua kali file ini untuk memasang Cloudflare Tunnel (cloudflared) sebagai Windows service.
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0pasang-cloudflared.ps1"
