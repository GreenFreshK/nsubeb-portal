@echo off
rem Stops the portal database properly, so nothing is lost. Run it before shutting down the computer.
cd /d "%~dp0.."
set /p MYSQL_PWD=<storage\phase5-root
C:\xampp\mysql\bin\mysqladmin.exe --no-defaults -h127.0.0.1 -P3387 -uroot shutdown && echo The database is stopped.
set MYSQL_PWD=
pause
