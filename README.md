# Beacon

A PHP-based web application for Alumni Tracer.

## Overview

Beacon is a lightweight PHP application built around a modular structure with dedicated directories for authentication, configuration, database migrations, and business logic. It includes user management capabilities with security safeguards such as password verification and last-role protection on user deletion.

## Requirements

- PHP (version compatible with the codebase)
- A supported database (MySQL/MariaDB or similar — see migration files)
- A web server (Apache, Nginx, or PHP's built-in server)

## Project Structure

```text
beacon/
├── config/
│   └── config.php          # App bootstrap, DB connection, and env loading
├── database/               # SQL migration files (run in order)
├── public/                 # Web root (point server here)
│   ├── index.php           # Login entry point
│   ├── admin/              # Admin dashboard & user management
│   ├── alumni/             # Alumni dashboard & survey
│   ├── auth/               # Password change & sign out
│   ├── employer/           # Employer dashboard & feedback
│   ├── manager/            # Manager panel (alumni & employer views)
│   └── user/               # Default user dashboard
├── samples/
│   └── alumni.csv          # Sample CSV for alumni import
├── src/                    # Shared helper functions
├── .env.sample
├── composer.json
└── README.md
```

## Installation

1. **Clone the repository**
   ```bash
   git clone https://github.com/cliffamadeus/beacon.git
   cd beacon
   ```

2. **Install dependencies**
   ```bash
   composer install
   ```

3. **Configure the application**
   - Copy `.env.sample` to `.env` and fill in your database credentials.
   - Update `BASE_URL` in `config/config.php` if needed (e.g. `http://localhost:8000` for PHP's built-in server).

4. **Run database migrations**
   - Apply the SQL files in `database/` in order (starting from `000_initial_schema.sql`) to set up the schema.

5. **Start the application**
   ```bash
   php -S localhost:8000 -t public
   ```
   Then navigate to `http://localhost:8000` in your browser.

## Usage

- Access the login page to authenticate.
- Administrators can manage users via the admin interface.
- Sign out when finished to end your session.

## Contributing

1. Fork the repository
2. Create a feature branch (`git checkout -b feature/your-feature`)
3. Commit your changes (`git commit -m 'Add your feature'`)
4. Push to the branch (`git push origin feature/your-feature`)
5. Open a Pull Request

## License

No license specified. Please contact the repository owner for usage terms.

## Author

**cliffamadeus** — [GitHub Profile](https://github.com/cliffamadeus)