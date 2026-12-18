@echo off
rem Velocity: starts the database and servers, opens the app in its own window,
rem and stops everything again when that window is closed.
rem Keep a copy of this file anywhere (the Desktop is fine); the work is done by velocity.ps1.
rem Next to velocity.ps1 it uses that one; a copy elsewhere uses the project's own folder.
set "PS1=%~dp0velocity.ps1"
if not exist "%PS1%" set "PS1=C:\xampp\htdocs\1Projects\Personal\Velocity\scripts\velocity.ps1"
start "" /min powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "%PS1%"
