# THE UX HEIST — PHP + MySQL

A responsive accessibility-learning game for the Nuit de l'Info challenge. Built with PHP, MySQL, HTML, CSS and vanilla JavaScript. No framework or Composer installation is required.

## Requirements
- XAMPP (Apache + MySQL)
- PHP 8.0+ recommended
- MySQL / MariaDB
- A modern browser

## Installation (Windows / XAMPP)
1. Extract the `the_ux_heist` folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** from XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`.
4. Choose **Import**, select `database.sql`, then click **Import** / **Go**.
5. If your MySQL root account has a password, edit the database credentials at the top of `index.php` (`$dbPass`).
6. Open `http://localhost/the_ux_heist/`.
7. Create an operator account. You can then log in with the same account.

## Included features
- Registration and login with password hashing.
- Dashboard with XP, level, virtual Hacker Chips and mission progress.
- Five accessibility learning missions with server-side answer validation.
- Risk Roulette with random learning category selection; no betting or real money.
- Bluff Card quiz with one-time server-side reward.
- GHOST accessibility coach with an honest offline knowledge fallback.
- Guided before/after demo scanner. Its checklist is explicitly a training simulation, not a complete automated WCAG audit.
- Accessibility preferences: larger text, high contrast, reduced motion and a spacious sans-serif font.
- Achievement wall and reward history.
- MySQL persistence and unique reward keys to prevent duplicate rewards.

## Database configuration
Default XAMPP values:
- Host: `localhost`
- Database: `ux_heist`
- Username: `root`
- Password: empty

These can be changed at the top of `index.php`, or supplied as environment variables: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`.

## Important implementation notes
- This is a hackathon-ready educational prototype, not a certified accessibility auditing product.
- GHOST uses a predefined offline knowledge base. It does not pretend to be a live LLM.
- The scanner verifies only the three guided sample repairs. It does not claim full WCAG conformance.
- Mission rewards are validated in PHP and duplicate reward events are blocked by a database unique key.
- For a public deployment, add HTTPS, secure cookie settings, rate limiting, email verification, stronger account recovery, logging and a production secrets manager.

## Suggested 5–8 minute demo
1. Register a new operator.
2. Show the dashboard and mission map.
3. Spin Risk Roulette.
4. Complete one or two missions and show the XP / Chips change.
5. Ask GHOST about keyboard navigation or contrast.
6. Solve the Bluff Card.
7. Open Access Scanner, apply demo repairs and run the checklist again.
8. Turn on larger text / high contrast in Accessibility Center.
9. Show the achievement wall and reward history.

## Project structure
```text
the_ux_heist/
├── index.php
├── database.sql
├── README.md
└── assets/
    ├── style.css
    ├── app.js
    └── abstract-mark.svg
```
