# Docker Setup

Run HealthBridge locally with PHP, Apache, MySQL, and Redis.

## Start

```bash
cd docker
cp .env.example .env
docker compose up --build -d
```

## Stop

```bash
cd docker
docker compose down
```

## Services

- App: `http://localhost:8080`
- MySQL: `localhost:3307`
- Redis: `localhost:6380`
