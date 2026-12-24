# ADR-0002 — One live search per destination, and keeping the prices it finds

**Status:** Accepted
**Date:** 24 December 2026
**Scope:** `sphinx_holidays`: the hotel page's live search, a hotel's package
prices, the calendar and "from" prices, the scheduled jobs that search.

## Context

- Sphinx allows **10 live searches a minute for the whole store**, hotels and
  packages together, in production too (their answer of 24 December 2026).
  Reading a search's results has a limit of its own: 2,000 a minute.
- A hotel search is always for its **whole destination**. One search in Side
  brought 252 hotels, and the page kept one of them: five hotels opened in
  Mamaia for the same dates were five searches.
- At the limit the page hung until Sphinx took searches again, up to a minute.
- The offer Sphinx **saves** for a hotel (`cache/hotels`) is often not its
  cheapest room, and sorting does not change that. Of 329 saved offers compared
  with the live search, 231 were for another room, typically 57% dearer. The
  live search has the exact price, for every hotel of the destination.
- Sphinx's documentation asks not to build price lists by searching. Keeping
  what our searches found anyway is up to us (same answer).

## Decision

**1. One search per destination, dates and guests** (`SharedHotelSearch`). What
is kept is the search (its first cursor), not its results, for
`cache_ttl_search` (900 s). Any hotel of the destination reads it from the
start, also while it still runs. The hotel's own offers are cached as before,
until about the same moment, and at least 5 minutes so the guest can book.
`refresh=1` (an offer that cannot be booked any more) starts a new search. A
kept search Sphinx no longer has is replaced by a new one.

**2. The limit is a wait the page shows** (`LiveSearchLimit`,
`SphinxHttpClient::postNow()`). A refused search comes back at once with the
seconds to wait; the page says so and asks again by itself, at most 3 times.

- The prices of the departures next to the chosen one are looked up only while
  more than 5 searches are left in the minute.
- A scheduled job pauses when 4 or fewer are left.

**3. The prices found are kept for 48 hours** (`LiveHotelPrices`, table
`sphinx_live_prices`): the cheapest offer per hotel, check-in date and nights,
for two adults in one room, from customers' searches, the availability check
and the meal-plan job. A search read to its end also says which hotels have
**no room**. These prices go before Sphinx's saved offers in the calendar, the
"from" price, the catalog price and the nearby dates.

## Measured on the development server (24 December 2026)

- Three readers of one running search, started 0, 1.5 and 4 s after it: each got
  the whole list (about 5,760 offers).
- The same search read again after 5 and 16 minutes: the same 2,018 offers, in
  one request of 2.5 s.
- A second hotel of a destination: no search, results in 3.5 s instead of 15 s.
- The search refused at the limit: answered in 0.7 s instead of about 53 s.

## Consequences

- Prices for the calendar cost no extra request and are the hotel's own. Dates
  nobody asked about, and stays of other lengths than the calendar's, still
  depend on Sphinx's saved offers.
- Package searches are asked per hotel, so hotels cannot share them; each
  hotel's answer is cached as before.
- The night jobs now leave out the suppliers the store ignores
  (`ignore_domains`), as the shoppers' searches do: a hotel only they have is
  not available in this store.
- With the search cache off (`enable_api_cache`), nothing is shared.
