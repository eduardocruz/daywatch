# Daywatch

Open source, drop-in reporter for a Watch server (TwentySeven Watch is the reference one). Install it, set two variables, and the app reports on itself: no code in routes, controllers or jobs.

It captures, through Laravel's own events:

- **Requests**, named by route pattern (`GET /contacts/{id}`), with status, duration and user id.
- **Exceptions**, everything Laravel reports (handled or not), with class, message and location.
- **Queued jobs**: every run, its duration and whether it failed.
- **Scheduled tasks** and **Artisan commands**.

## Install

```sh
composer require eduardocruz/daywatch
```


```dotenv
WATCH_TOKEN=tlw_...            # shown once when the app is added in /watch; it identifies the app
WATCH_REQUEST_SAMPLE_RATE=1.0  # optional: share of successful requests to report; failures are always reported
```

The token is all an app needs. `WATCH_URL` defaults to `https://twentyseven.eduardocruz.com`; set it only to report somewhere else.

Check the connection:

```sh
php artisan watch:test
```

## Behavior

- Events are collected in memory and sent in one batch after the response is sent, and after every queued job. A request never waits on Watch.
- Sending uses a 1 second timeout, and every listener swallows its own errors. If Watch is down, events are dropped and the app carries on.
- `config/watch.php` lists ignored paths (`up`, `livewire/*`, `pulse*`, `horizon*`, `telescope*`) and ignored commands (`schedule:run`, `queue:work`, and other loops).
- Not captured yet: queries, cache, mail, notifications, outgoing requests, logs.
