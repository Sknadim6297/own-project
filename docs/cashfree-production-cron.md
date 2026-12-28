# Cashfree reconciliation cron

Production hosts must run Laravel's scheduler every minute:

```
* * * * * php /path/to/public_html/artisan schedule:run >> /dev/null 2>&1
```

The scheduler runs `cashfree:reconcile` every five minutes. The command uses `withoutOverlapping(10)` and an application cache lock named `cashfree-reconcile`, so a slow run cannot overlap the next one.

`php artisan serve` does not start the scheduler. Local recovery still works with:

```
php artisan cashfree:reconcile
```

Permanent slot conflicts, refund-review items, and slots waiting for customer approval stay on Admin → Payment Recovery and are not retried automatically.
