# Articles REST API

A small REST API in pure PHP, with no framework and no PHP packages. It also includes
a basic web page and Swagger UI for trying the API in a browser.

**Requires:** PHP 8.1+ (command line), or Docker.

## Run

From this folder:

```bash
php server.php
```

The API is now at `http://127.0.0.1:8000`. Press Ctrl+C to stop. To use another
address: `php server.php 127.0.0.1:9000`.

Without PHP installed, use Docker:

```bash
docker run --rm -it --init -p 8000:8000 -v "$PWD":/app -w /app php:8.1-cli php server.php 0.0.0.0:8000
```

> Start it with `php server.php`, **not** `php -S`. See "Why a custom server" below.

## Try it in a browser

| URL | What it is |
|---|---|
| http://127.0.0.1:8000/ | Web page to list, create, edit and delete articles |
| http://127.0.0.1:8000/docs | Swagger UI: open an endpoint, then press Execute |
| http://127.0.0.1:8000/openapi.json | OpenAPI description used by Swagger UI (can be imported into Postman) |

Swagger UI is loaded from a CDN, so `/docs` needs an internet connection. The API and
the web page work offline.

## Endpoints

| Method | Path | Success | Errors |
|---|---|---|---|
| POST | `/articles` | 201 + article | 400, 422 |
| GET | `/articles` | 200 + list | |
| GET | `/articles/{id}` | 200 + article | 404 |
| PUT | `/articles/{id}` | 200 + article | 400, 404, 422 |
| DELETE | `/articles/{id}` | 204, no body | 404 |

- `title`, `content` and `author` are required, non-empty strings for both POST and PUT.
- `id` and `created_at` (UTC, ISO 8601) are set by the server. If a client sends them, they are ignored.
- 400 = the body is not a valid JSON object; 422 = valid JSON, but the fields are invalid.
- An unknown route returns 404, and an unsupported method returns 405.

Error format:

```json
{"error": {"message": "Validation failed.", "fields": {"title": "This field is required."}}}
```

## Test

Automated end-to-end tests (they start their own server on port 8099):

```bash
php tests/run.php
```

Or with Docker:

```bash
docker run --rm -v "$PWD":/app -w /app php:8.1-cli php tests/run.php
```

Manually with curl:

```bash
# Create
curl -i -X POST http://127.0.0.1:8000/articles \
  -H "Content-Type: application/json" \
  -d '{"title":"Hello","content":"My first article","author":"Jack"}'

# List
curl -i http://127.0.0.1:8000/articles

# Get one
curl -i http://127.0.0.1:8000/articles/1

# Update
curl -i -X PUT http://127.0.0.1:8000/articles/1 \
  -H "Content-Type: application/json" \
  -d '{"title":"Hello again","content":"Edited","author":"Jack"}'

# Delete
curl -i -X DELETE http://127.0.0.1:8000/articles/1

# Validation error (422)
curl -i -X POST http://127.0.0.1:8000/articles \
  -H "Content-Type: application/json" -d '{"title":123}'
```

In Postman, use the same URLs with Body > raw > JSON.

## Structure

```
server.php                 Entry point: creates the objects and starts the server
src/HttpServer.php         Reads HTTP requests from a socket, writes responses
src/App.php                Routing and central error handling
src/ArticleController.php  One method per endpoint
src/ArticleValidator.php   Input validation
src/ArticleRepository.php  In-memory array storage
src/Article.php            The Article object
src/StaticFiles.php        Serves the files in public/
src/Request.php, Response.php, HttpException.php
public/                    Web page (index.html, app.js, style.css), docs.html, openapi.json
tests/run.php              End-to-end tests
```

## Why a custom server

With `php -S` or PHP-FPM, PHP variables are cleared after every request, so an
article created by POST would be gone by the next GET. This project runs as one
long-lived process instead, which keeps the array in memory as the assignment asks.

Limitations: data is lost when the server stops, and requests are handled one at a
time. For production, use Nginx + PHP-FPM with a database; only
`ArticleRepository` and the entry point/HTTP layer would need to change.
