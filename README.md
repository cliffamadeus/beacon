# Beacon

A PHP-based web application for Alumni Tracer.

## Overview

Beacon is a lightweight PHP application built around a modular structure with dedicated directories for authentication, configuration, database migrations, and business logic. It includes user management capabilities with security safeguards such as password verification and last-role protection on user deletion.

## Requirements

- PHP (version compatible with the codebase)
- A supported database (MySQL/MariaDB or similar — see migration files)
- A web server (Apache, Nginx, or PHP's built-in server)

## Installation

1. **Clone the repository**
   ```bash
   git clone https://github.com/cliffamadeus/blitz.git
   cd blitz
   ```

2. **Configure the application**
   - Update the files in `config/` with your database credentials and environment settings.

3. **Run database migrations**
   - Apply the SQL files in `database/` in order (e.g., `000_initial_schema`) to set up the schema.

4. **Start the application**
   ```bash
   php -S localhost:8000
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