# Start the MPP USIM Portal

1. Open **XAMPP Control Panel** and click **Start** beside **MySQL**. If it shows **Stop**, MySQL is already running.
2. In File Explorer, open **CLAUDE FYP 2** on your Desktop. Open **mpp-usim-portal** twice until you see the file named **artisan**. Click the address bar, type `powershell`, and press **Enter**.
3. Run the command below. Keep the window open and visit the address it prints, usually [http://127.0.0.1:8000](http://127.0.0.1:8000).

   ```powershell
   php artisan serve
   ```

**For email and background notifications**, open a second PowerShell window from the same folder and run `php artisan queue:work`. Leave it open while testing.

**To stop**, press **Ctrl+C** in each PowerShell window.

For staging setup, see the [deployment guide](deployment-guide.md).
