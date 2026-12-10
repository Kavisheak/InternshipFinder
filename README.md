# InternshipFinder (InternSpark)

Full-stack internship finder website.

- `frontend/` – React + Vite + Tailwind client (from InternSpark2.2)
- `backend/` – PHP API with PHPMailer (from InternBackend)

## Setup

### Frontend
```bash
cd frontend
npm install
npm run dev
```

### Backend
1. Serve the `backend/` folder with PHP (e.g. XAMPP) and configure the database in `backend/config/Database.php`.
2. Copy `backend/.env.example` to `backend/.env` and set your Gmail SMTP username and app password.
