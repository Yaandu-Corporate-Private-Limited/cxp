# Staff search and branch context

The search dialog uses the feedback, case and ticket list endpoints. Every list retains its existing resource permissions and accepts an optional branch filter. Case and ticket searches match titles or references. Feedback uses the existing hashed keyword index or a reference. Searches run on submit and request five rows per category.

The branch selector is stored per staff member in the current browser tab. It defaults the feedback inbox, case and ticket queues, reports and staff search. Page filters can further refine those views. Branch selection is independent of permissions and is validated against the server-provided directory.
