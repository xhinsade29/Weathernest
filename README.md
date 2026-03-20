# WeatherNest - Local MySQL Setup Guide

WeatherNest is an ESP32-based weather monitoring system with a PHP/MySQL backend. This guide will help you set it up locally using XAMPP/WAMP or any local MySQL server.

## 🚀 Quick Setup

### Prerequisites
- XAMPP, WAMP, or MAMP installed (or any local MySQL + PHP server)
- ESP32 development board with DHT22 sensor
- Arduino IDE with ESP32 board support

### Step 1: Database Setup

1. **Start your MySQL server** (via XAMPP/WAMP control panel)
2. **Open phpMyAdmin** (usually `http://localhost/phpmyadmin`)
3. **Run the setup script**:
   - Open `weathering/setup.sql` in a text editor
   - Copy the entire contents and paste it in phpMyAdmin's SQL tab
   - Click "Go" to execute

   **Or run via MySQL CLI:**
   ```bash
   mysql -u root -p < weathering/setup.sql
   ```

4. **Update database credentials** (optional but recommended):
   - The script creates a user `weathernest_user` with password `yourpassword`
   - Change this password in the SQL script before running
   - Update the credentials in `weathering/api.php` (lines 20-21)

### Step 2: PHP API Configuration

1. **Configure database connection** in `weathering/api.php`:
   ```php
   define('DB_HOST',  'localhost');
   define('DB_USER',  'root');          // Change to your MySQL user
   define('DB_PASS',  '');              // Change to your MySQL password
   define('DB_NAME',  'weathernest');
   define('API_KEY',  'my_secret_key_123');  // Change this for security
   ```

2. **Ensure the files are accessible**:
   - Place the `weathering/` folder in your web server's root directory
   - For XAMPP: `C:/xampp/htdocs/weathering/`
   - For WAMP: `C:/wamp/www/weathering/`

3. **Test the API**:
   ```
   http://localhost/weathering/api.php?q=status
   ```
   You should see a JSON response with database status.

### Step 3: ESP32 Configuration

1. **Open the Arduino sketch**: `weathering/esp32_mysql/esp32_mysql.ino`
2. **Update WiFi credentials**:
   ```cpp
   const char* ssid = "YOUR_WIFI_SSID";
   const char* password = "YOUR_WIFI_PASSWORD";
   ```
3. **Update API endpoint**:
   ```cpp
   const char* server = "192.168.1.100";  // Your computer's IP address
   const char* endpoint = "/weathering/api.php";
   const char* apiKey = "my_secret_key_123";  // Must match api.php
   ```
4. **Upload the sketch** to your ESP32

### Step 4: Web Dashboard

Access the weather dashboard:
- **Static version**: `http://localhost/weathering/dashboard_static.html`
- **MySQL version**: `http://localhost/weathering/dashboard_mysql.html`

## 📊 Database Schema

The setup creates a single table `readings` with the following structure:

| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED AUTO_INCREMENT | Primary key |
| temp | FLOAT(5,2) | Temperature in Celsius |
| humidity | FLOAT(5,2) | Relative humidity % |
| heat_index | FLOAT(5,2) | Feels-like temperature |
| dew_point | FLOAT(5,2) | Dew point temperature |
| rssi | SMALLINT | WiFi signal strength dBm |
| uptime_s | INT UNSIGNED | ESP32 uptime in seconds |
| created_at | DATETIME | Timestamp of reading |

## 🔧 API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/api.php` | Insert new reading (ESP32) |
| GET | `/api.php?q=latest` | Get latest reading |
| GET | `/api.php?q=history&limit=50` | Get last N readings |
| GET | `/api.php?q=stats` | Get 24h statistics |
| GET | `/api.php?q=status` | Get database status |

## 🛠️ Troubleshooting

### Database Connection Issues
- Verify MySQL is running in XAMPP/WAMP control panel
- Check credentials in `api.php` match your MySQL setup
- Ensure the `weathernest` database exists

### API Not Responding
- Check PHP error logs: `C:/xampp/apache/logs/error.log`
- Verify file permissions on the `weathering/` folder
- Test with `http://localhost/weathering/api.php?q=status`

### ESP32 Connection Issues
- Verify your computer's IP address (use `ipconfig` in Windows)
- Check that both devices are on the same WiFi network
- Monitor Serial Monitor in Arduino IDE for debug messages

### Data Not Appearing
- Check API key matches between ESP32 and `api.php`
- Verify database table exists: `SHOW TABLES;`
- Check recent entries: `SELECT * FROM readings ORDER BY created_at DESC LIMIT 10;`

## 🔒 Security Recommendations

1. **Change the default API key** in both `api.php` and ESP32 sketch
2. **Use the dedicated database user** instead of root for production
3. **Set strong passwords** for database users
4. **Consider HTTPS** if exposing the API outside your local network
5. **Limit API access** to your local network in production

## 📁 File Structure

```
Weathernest/
├── README.md                     # This file
├── dashboard_static.html         # Static demo dashboard
└── weathering/
    ├── api.php                   # PHP API backend
    ├── dashboard_mysql.html      # MySQL-powered dashboard
    ├── monitor_db.php            # Database monitoring script
    ├── setup.sql                 # Database setup script
    └── esp32_mysql/
        ├── esp32_mysql.ino       # ESP32 Arduino sketch
        └── dummy.h               # Header file
```

## 🎯 Next Steps

1. **Test the system**: Power on the ESP32 and verify data appears in the dashboard
2. **Customize**: Modify the dashboard HTML to suit your needs
3. **Expand**: Add more sensors or create custom alerts
4. **Deploy**: Consider moving to a proper web server for remote access

## 📞 Support

If you encounter issues:
1. Check the troubleshooting section above
2. Review the PHP error logs
3. Verify database connectivity with phpMyAdmin
4. Test API endpoints directly in a web browser

---

**WeatherNest** - Your personal weather monitoring solution 🌤️
