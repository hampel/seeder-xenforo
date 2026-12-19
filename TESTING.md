# TESTING

What this add-on touches, what breaks quietly, what the automated suite settles, and what still
needs a person.

## Surfaces

- **CLI commands** — `seeder:config`, `seeder:validate`, `seeder:run`, `seeder:list`,
  `seeder:clean` and `seeder:forget`. XenForo loads every add-on's command classes to list them,
  so one that cannot load stops every command on the forum.
- **`config.php`** — reads `$config['hampelSeeder']`, `enableMail`, and the type of the
  `emailTransport` option.
- **Members** — `seeder:run` writes `xf_user` and its option, profile, privacy, authentication
  and group-relation rows through the entity, with XenForo's clock moved to each member's
  registration date. Removal runs XenForo's own delete clean-up service inline. With
  `registered()`, through XenForo's `User\RegistrationService` instead, on a request made from
  given server values, with a copy of the mailer that sends and queues nothing, and the welcome
  message and trophies switched off for the save.
- **Forums, threads, replies, prefixes, attachments** — forums and prefixes through their
  entities; threads and replies through XenForo's `Thread\CreatorService` and `ReplierService`,
  with notifications never sent; attachments through `Attachment\PreparerService`, as real PNG
  files in `internal_data`. Removal deletes the entity, then any attachment files left unused.
- **Widgets** — through the `XF:Widget` entity, with the title phrase saved after it and, for an
  HTML widget, a master template saved before it, as XenForo's widget form does. Removal deletes
  the entity, which deletes the phrase and template, then the compiled file in
  `internal_data/code_cache/widgets` that XenForo leaves. An HTML widget is not in the sample.
- **Polls** — through XenForo's poll creator, saved with the thread as the thread form saves
  one. Votes are rows in `xf_poll_vote` followed by XenForo's own rebuild of the poll's totals,
  since its voting queues a webhook. A discussion forum's *Allowed thread types* setting is
  written into its type settings.
- **Tags** — made through the `Tag` entity and applied through XenForo's tag repository, not the
  thread creator, which only tags where the author has permission. XenForo deletes a tag nobody
  uses, so cleaning often finds seeded tags already gone.
- **Conversations** — through XenForo's `Conversation\CreatorService` and `ReplierService`, with
  notifications never sent. XenForo has no delete for a single message, so the factory removes one
  and corrects the conversation's counts and last message itself.
- **Profile posts** — through XenForo's `ProfilePost\CreatorService` and
  `ProfilePostComment\CreatorService` with the author as the visitor, notifications never sent and
  no address logged. The date is forced in after validation, which stamps the real time.
- **Custom user fields** — the field through its entity, with its phrases; values through the
  member's profile as an administrator sets them. XenForo keeps its list of fields for the life of
  the process and rebuilds it at the end of the request, so the factory forces both.
- **User upgrades** — records through their entities and groups through XenForo's group change
  service; XenForo's upgrade service and repository only when hooks are asked for. A payment
  profile, which XenForo never deletes, is removed by deleting its row.
- **Resource Manager resources** — through `XFRM:ResourceItem\Create`, as a fileless resource, with
  the dates of the resource, its description and its version all set by hand. A rating through
  its entity, since the rating service alerts the author; a featured resource through the featured
  content entity, since that service writes the moderator log and queues a webhook. A discussion
  thread through `ThreadFactory`, with the category's forum hidden from the Resource Manager
  while the resource saves so that it does not start one of its own.
- **Bans** — the `XF:UserBan` entity, which sets the member's banned flag itself and adds the
  forum's banned user group where one is set.
- **Media Gallery items** — a real PNG through the gallery's attachment handler, which makes the
  holding record and thumbnail; the item through its entity; albums through `XFMG:Album\Creator`;
  comments through their entity, which rewrites the item's and the category's comment counts.
  Files in `internal_data/attachments`, `data/attachments` and `data/xfmg`.
- **Other ways into an account, and activity without content** — connected account, two-step,
  passkey, remember key, confirmation, login IP, who-is-online, alert and follow rows, each through
  its entity (two-step through XenForo's `TfaRepository`). None is recorded: XenForo's member
  delete removes them all. A member without a password is given XenForo's own no-password scheme
  before the save; one without authentication is saved whole and has that record deleted.
- **Reactions** — through the `ReactionContent` entity, not XenForo's reaction repository, which
  alerts the author and queues a webhook. The save rewrites the content's reaction summary, so the
  content is silenced first. Published to the news feed by hand, with the date corrected.
- **Content states** — moderated content is inserted in that state; deleted content is posted and
  then soft-deleted through `softDelete()` once its replies and reactions exist.
- **Who is online** — `xf_session_activity`, written in bulk with multi-row inserts and no entity.
  Each row is recorded; removal is a multi-row delete by key. A row whose key is already in the
  table is skipped and not recorded.
- **The server error log** — entries written through the `ErrorLog` entity as data. Other add-ons
  read this table and send what they find: see *Fragile points*.
- **Administrators** — the member, then the `Admin` entity, which sets the member's flag and
  writes the permission entries. Removed by XenForo's member clean-up. A seeded administrator can
  sign in to the admin control panel.
- **Moderators** — the member, then the `Moderator` entity, which sets the member's flag, and for
  a moderator of one node a `ModeratorContent` row. No moderator permissions are written. Removed
  by XenForo's member clean-up.
- **User groups and permissions** — the `UserGroup` entity, then XenForo's permission service,
  which writes the group's permission entries, global and on a node. A member given permissions joins the group before
  being saved, so XenForo builds their permission combination with it. Deleting a group is
  XenForo's own: its entries go, the style cache is marked changed and the CSS cache emptied, and
  a job removes every permission combination no member has. Not in the sample, for the CSS cache.
- **Categories and the node tree** — the `Node` entity with its `Category` or `Forum` row, then
  XenForo's deferred tree rebuild run at once so the next node can go inside it. Removal is the
  node's own deletion, deepest first.
- **The moderator log** — rows inserted one at a time with `insert()`, never the entity or
  XenForo's logger, each id recorded as the insert gave it, and removed by id. Two add-ons on a
  forum can react to a moderator action as it is taken, by extending the logger or on the entity's
  save; neither sees a row. The bulk writer refuses a table another add-on has given a column with
  no default.
- **The job queue** — failed jobs and queued jobs as rows inserted one at a time, each id recorded
  as the insert gave it and removed by id; XenForo has no entity for either table. A queued job is
  due years ahead, names a class that does not exist and carries a `seeder-` unique key, which
  the drain at the end of a run and a clean skips, since `runById()` ignores the date.
- **A member's history** — the change log is XenForo's own behaviour, written as each change is
  saved through the `User`, `UserProfile`, `UserOption` and `UserPrivacy` entities with the clock
  moved and the editor as the visitor. Username changes are `UsernameChange` entities with the new
  name trusted, as XenForo's own log of a change trusts it; a pending one puts itself in the
  approval queue. A rejection is the `User` entity's own `rejectUser()`, as the moderator. All of
  it goes in XenForo's member clean-up.
- **IP logs** — rows written through the `Ip` entity with their dates given, as XenForo's own
  `logIp()` writes them with the date left to the column default. A member's go with the member,
  through XenForo's clean-up and Seeder's sweep of `xf_ip` by member. A post's go with the post:
  XenForo leaves them for its pruning, so Seeder deletes them itself. A seeded post points at its
  row through `ip_id`, as a posted one does.
- **The admin log** — entries written through the `AdminLog` entity as data; XenForo itself
  writes that table with a query. An entry for the control panel's front page has an empty path,
  which the entity refuses, so it is saved with one and then updated. XenForo prunes the table by
  age.
- **The spam trigger and email bounce logs** — entries written through the `SpamTriggerLog` and
  `EmailBounceLog` entities as data; no spam check is run and no mailbox is read. An entry for a
  message refused outright has a null content id, which the entity refuses, so it is saved with 0
  and then updated. XenForo prunes both tables at 30 days.
- **API keys** — through the `ApiKey` entity, not XenForo's key manager service, which emails
  every super administrator. A run prints key values: they are live credentials on that forum.
- **Warnings** — definitions through their entity and three phrases; warnings through the
  `Warning` entity, not XenForo's warn service, which queues a webhook and can send a conversation.
  Saving a warning saves the post it is about and the member it was given to, so both are
  silenced first.
- **The job queue** — run and clean both run the jobs they queued before returning, and rebuild
  the board statistics cache.
- **Schema** — one table, `xf_hampel_seeder_record`, created on install and dropped on uninstall.
  No columns on core tables.
- **Entity deletion** — `seeder:clean` deletes recorded entities of any type through the entity
  system, so every add-on's delete behaviour for that type runs.
- **Code event listener** — `hampel_admin_api_redaction`, another add-on's event, answered with
  this add-on's secrets: none. Never fired on a forum without that add-on.
- **Code event listener** — `addon_pre_uninstall`, hinted to this add-on, refuses the uninstall
  while a batch is recorded. XenForo marks the add-on as processing before it fires the event, so
  the listener takes that mark back before it throws.
- **Phrase** — one, the uninstall refusal, since the control panel shows it to an administrator.
- No class extensions, template modifications or options.

## Fragile points

- **The mail transport option holds credentials.** `seeder:config` prints its type only.
- **Faker falls back to `en_US` silently**, provider by provider, for a locale it does not know.
  `seeder:validate` warns when a locale has no providers at all.
- **Post dates.** XenForo's services stamp the real time during validation; the factories force
  the content's date in afterwards. A XenForo release that changes that flow breaks backdating
  quietly: content would all be dated now.
- **Deleting content is moderator-logged by default**, and other add-ons hook that log. Seeded
  entities have it switched off.
- **XenForo's permission builder caches the forum tree per process.** Dropped before queued jobs
  run, or a rebuild after cleaning writes a deleted forum's permission rows back.
- **A failed delete leaves a transaction open.** Each removal runs in its own and is unwound to
  where it started, reading the adapter's savepoint count by reflection.
- **Seeded error log entries are read by whatever reports on that log.** The quiet period - no
  entry within two hours of now - is all that keeps them from anything that posts new errors as
  they appear, and it rests on such a thing looking only at recent entries. Anything that selects
  by row id, or by a longer window, reports them. Known readers are named in
  `Seed\ErrorLogSeeder::READERS`; add to it when another turns up.
- **Cleaning seeded error log entries lowers the log's highest id.** A reader that keeps the id
  of the last entry it forwarded then holds one past the end of the table. One was seen, on
  2026-10-11, to treat that as an emptied log and be due to forward every real entry again.
- **A guest's who-is-online row is keyed by its address.** A seeded row at a real visitor's address
  would replace theirs and then be deleted with the batch. Addresses come from reserved ranges,
  and a key already present is left alone.
- **Bulk rows skip everything an entity save does.** Right for a table whose rows stand alone and
  wrong for anything else.
- **A key that is not text** - a binary address - is stored base64-encoded inside the record's
  JSON, since raw bytes cannot go into JSON.
- **A key longer than the record column** was cut short up to 1.0.0b11, so the clean missed its
  row. The column is 1,024 bytes from 1.0.0b12, the recorder refuses a longer key, and a bulk
  factory records a chunk before writing it. Batches recorded by an earlier version keep their
  cut keys: cleaning one still leaves those rows.
- **A column default of `\\XF::$time` is evaluated once per process**, when the entity's structure
  is first built. With the clock moved, that freezes the default at whatever moment the first
  entity of that kind happened to be saved - so a date left to its default is wrong for every one
  after it. Known cases are set by hand: deletion log, attachment dates, the reaction feed row.
  Any new factory has to check the dates of every row its save writes.
- **A warning past its expiry is saved live and then expired**, in two steps under two clocks, so
  XenForo applies and removes its points itself. Saved in one step it would stay live for ever.
- **Warning actions are the forum's.** A seeded warning that takes a member past a threshold
  triggers whatever the forum has configured - a ban, a group change. XenForo reverses it when the
  warning is removed; that reversal has only been run on a forum with no actions set.
- **Some jobs are queued only when the request ends** (`\XF::runOnce()`), after a naive drain has
  finished. The drain releases them first; without that a conversation left its search re-index
  queued behind every run.
- **XenForo quietly blanks a choice a field does not offer.** The member factory checks choices
  itself for that reason.
- **An upgrade held past its end is expired by XenForo's cron**, through the downgrade service,
  which alerts the member and fires other add-ons' hooks. The factory refuses to create one.
- **Hooks on upgrades are other add-ons' code.** With `hooks=1` their jobs are queued and the drain
  runs them; what they do is theirs. The suite loads no other add-on, so it proves only that the
  rows come out the same by either route.
- **Registration hooks are too, and the suite's stand-in extends the service only once.** PHP
  cannot declare the proxy XenForo builds for an extension twice, so one test in a process can
  extend `User\RegistrationService`; that test carries every assertion the extension is needed
  for. The mail switch is a copy of the mailer with its queue flag cleared through a bound
  closure, since XenForo gives that flag no setter - a XenForo release that renames it would leave
  queued mail going out, and the suite's queued mail from the stand-in is what would say so.
- **Some add-ons finish a delete at the end of the request.** The gallery recounts an owner's
  quota and rebuilds an album's thumbnail then - by which time a clean has deleted the owner and
  the album, and XenForo logs a server error for each. The cleaner ends each removal as its own
  request would (`\XF::triggerRunOnce()`). Found on 2026-10-11 as thirteen error log rows.
- **XenForo rolls back every open transaction when it logs a server error.** Anything inside a
  removal that logs one undoes the removal, and code that carries on then writes outside a
  transaction. The cleaner checks its transaction is still open before deleting a record, and
  runs deferred work only after the commit. Found on 2026-10-11, when `seeder:validate` left one
  member with no record of it.
- **An emptied album says it has no thumbnail while the file is still there**, so the gallery's own
  delete leaves it. The album factory deletes the file itself.
- **An album's thumbnail is dated by the real clock**, whatever the dates of its items. It is a
  cache-busting stamp, not a date anyone is shown.
- **A member is saved before their extras are written, and recorded after.** A failure between the
  two would leave a member nothing could remove, so the factory removes them itself. Found on
  2026-10-11 as one stranded member.
- **The passkey table's `aaguid` column is `NOT NULL`, 32 characters**, where the entity calls it
  nullable.
- **XenForo 2.3.0 keeps an entity's cascaded saves after it is saved**; later releases clear them.
  A thread made by the creator service then re-saved its first post on every later save, and a
  reaction to that post threw. The factory clears the link after each save, by reflection. Found
  on 2026-10-11 by running at the declared floor.
- **XenForo 2.3.0's member clean-up does not remove passkeys.** The member factory does.
- **The content activity log has each thing on its own date**: a reply, comment or review, a
  reaction and a vote are logged on theirs. This list and the README said until 2026-12-20 that
  it was always dated today, which was never so for replies; another add-on's session noticed.
  `ActivityTest` now checks replies and reactions.
- **XenForo leaves out of that log what is older than it keeps, by its own clock**, so views are
  added with the clock at the real time. With it moved back to the content's date, as it is for
  the save, every old day would be let in.
- **Member names are the forum's to judge.** Length limits, the match pattern and the censor list
  all vary by forum, so the factory asks the entity and tries another name on a refusal.
- **Faker reseeds at random when a generator is destroyed**, which would end a seeded run's
  reproducibility part-way through.
- **Another add-on's tables.** A row-count comparison across a seed and a clean will show any
  add-on that logs job runs or page views; that is theirs, not a leak.
- **A release built without `vendor/` installs nothing useful.** `build.json`'s exec steps cannot
  fail the build, so `Setup::checkRequirements()` refuses the install instead.

## Automated

```bash
vendor/bin/phpunit
vendor/bin/phpunit --order-by=random
```

**Run it in a bare sandbox as well before a release**, mounting the working copy read-only: a forum
with no other add-on and no content finds a test that leans on this forum. First done on 2026-12-08
for 1.1.0, on XenForo 2.3.14 with PHP 8.3: three tests failed there and passed here - the sample
test counting Resource Manager and Media Gallery tables the forum did not have, the permissions
clean test expecting XenForo's job to leave the forum's own unused permission combinations, and the
error log test's count of job-queue entries, which depends on how many add-ons the forum has. All
three fixed; then 428 tests, none skipped, in both places. On 2026-12-20 for 1.2.0, on the same
versions: 436 tests, none skipped, in both places.

Covers: every command class the add-on ships is one XenForo can load, against the full list, so
a command added without a test fails; the guard opens only on a literal `true`;
`config` shows each value's source, prints no transport setting but its type, and sends nothing;
`validate` exits 0, 1 and 2 as documented with and without `--strict`; a check that throws becomes
a `[fail]` row and does not end the run. For records: an entity is recorded once, with the real
date; clean removes a batch newest first and nothing outside it; an entity already gone, a removal
that throws and an entity type that no longer exists are each reported; clean refuses with seeding
off, on `n`, and with nobody to answer.

**The record tests write to the real database inside a transaction.** Each names its own batch and
none cleans every batch — on a forum holding real seeded content that would walk it, and an
entity's delete can do things a rollback does not undo. Keep it that way.

For seeding: the factory surface (states, sequences, counts, callbacks, copies); a member is whole,
dated inside the window, has a reserved-domain address and the run's password; names obey the
forum's length limit; no mail is sent and webhooks are off; cleaning members restores the row
counts; `seeder:run` refuses with seeding off, on bad input and on a batch that exists, prints JSON
and a summary on separate streams, and on a failing seeder exits 1 with its work recorded.

For content: a thread is a thread and its first post, dated as asked, with forum and member
counters right; replies are in date order and never precede their author; `recycle()`, `for()` and
`has()` create nothing beyond what they were given; the `with...()` states add up and stay on
reserved domains with no bare address; a prefix has its phrase and forum association; an attachment
is a real PNG and its file is gone after cleaning; a seeded forum cleans back to its starting
counts across eighteen tables with no alert, mail, watch, IP or moderator log row; a removal that
fails mid-transaction is undone and the rest still happen.

For the cleaner: a removal rolled back from under it keeps its record, and work put off to the end
of the request runs after each removal is committed - or, for a factory that settles together,
once after an unbroken run of its records, before the next factory's record is touched or the
clean ends.

For tags: new ones are made and recorded, existing ones used and left, names tidied, dates taken
from the thread, and a name the forum would not accept refused. For the cleaner: a removal that
loses a deadlock is tried again, and after three tries its record is kept.

For conversations: the conversation, its first message and each participant's rows carry the date
asked for; replies alternate authors among the participants and each is later than the last, never
in the same second; nobody is alerted, mailed or has an address logged; cleaning restores the
counts and the members' unread totals; removing one reply leaves the conversation pointing at the
one before. A silent recipient is a participant who never writes a reply and never reads it, a
reply given one as its author is refused, `silent(n)` leaves out whoever is already in it, a
conversation to one silent recipient cannot be answered, the starter cannot be silent, and the
seeder's `silent` sends that many conversations to a new member each.

For the `Resource` seeder's notice: `guests` with the forum's `preRegAction` option off says
approving makes nothing; with it on, or without `guests`, nothing is said.

For profile posts: one member's post on another's profile carries both, is visible, within the
length limit and in the news feed, with its webhook off and nobody alerted, mailed or with an
address logged; comments by other members and the owner count on the profile post, with its first
and last comment dates and latest comments right, and alert nobody; a status update is by the
profile's owner, and without `status()` a post drawn from recycled members never is; cleaning
restores the profile post, comment, news feed, alert, approval queue and deletion log tables; the
seeder makes the posts, statuses and members asked for.

For registration: a member `registered()` is saved through the service with another add-on's
extension of it running once, on the request given and at the registration date; the address is
logged as the registration's and is the member's first; the welcome mail and message, a trophy the
member would earn at once, and mail the extension sends and queues all go nowhere, and the mailer,
options and request are put back after; an extension that fails after the save leaves no member.
The forum's registration setup decides the state unless one is asked for, a forum that confirms
addresses leaves one confirmation row and sends nothing, and one that asks for a date of birth or
a location gets them. A refused registration says why and leaves nothing; cleaning restores every
table the registration wrote; the `User` seeder's `registered=1` registers every member and prints
its notice. `Context::withRequest()` gives the callback the values asked for, `GET` unless told,
and puts the real request back after a return and after a throw.

For fields and upgrades: a field has its phrases and choices and is known to the forum at once;
every kind of field takes a made-up value; an unknown field, an unknown choice and a rejected
value are refused; values go with the member or the field. An upgrade is not for sale; one held
ends in the future and puts the member in its groups, by either route; one run out has the dates
given, by either route, and leaves no group change and no alert; both seeders clean back to their
starting counts.

For Resource Manager and Media Gallery: only what happens on a forum without them - each factory and
seeder says so and creates nothing, a refusal is not logged as a server error, and the sample leaves
both out and makes nothing itself; a category refuses a parent of another kind, and category
permissions for a group that does not exist. **Creating and removing their content is not covered by
the suite**, which loads this add-on alone; see *Needs a human*.

For parameters: one that no seeder asks for exits 1, is named in the JSON and on standard error,
and leaves what was understood made and recorded; one that only a called seeder asks for is not
reported; one run's parameters do not excuse the next run's; a run that fails reports the failure
and no ignored parameters.

For account access: each way in writes the rows XenForo keeps for it, dated in the past, and sends
nothing; a member active without content has the login, alert and follows and no content; a named
member can be the other party; an unknown provider is refused before anyone is created; a member
whose extras fail is removed, not left unrecorded; the seeder cleans back to its starting counts
across eighteen tables. A moderated member is in the approval queue at their registration date, a
date given to one is the date in the queue, a member in any other state is not in it, and
removing the member takes the entry with them. A member without a password has XenForo's
no-password scheme and cannot log in with one while an ordinary member can; a member without
authentication has no such record, has every other row, and can still be removed. A banned member
has XenForo's ban record, dated after they joined, and the flag it sets; one moderator bans
however many are made, or the one named; a permanent ban takes a moderated member out of the
queue and a temporary one does not; with a banned user group set the member is in it, and
cleaning takes the ban, the group change and the membership; staff are refused as banned or
bouncing before anyone is created, and so is a ban that has already run out.

For reactions and states: a reaction updates the post's summary and its author's score, is dated
after the reactor joined, appears in the feed with its own date and alerts nobody; reactors are
never the author and never repeat; a moderated thread and reply are in the approval queue and not
counted; a deleted thread was posted, replied to, reacted to and then deleted, its log dated after
its last reply, its reactions no longer counted, and no moderator log written; attachments carry
their post's date; a featured thread has XenForo's featured content record at the thread's date,
writes no moderator log, and loses the record when cleaned; all of it cleans back to the
starting counts.

For forum types and search forums: a forum of each type has that type's settings and its threads
are of its type; a type the forum does not have is refused; an attribute the node has no column
for is set on the forum's own row; a search forum lists the visible threads of the forums it
searches and no others, with results dated when it was made; cleaning one leaves no node, no
row, no results and no member's own results; the seeders give each of several forums threads in
turn.

For polls and sticky threads: a thread with a poll is a poll thread with its choices and no votes;
votes come from the members given, one each, dated after the thread, and the poll's totals and
cached results agree with the rows; with `votedByAll()` every one of them votes; a forum takes the
thread types it is told to and a new one takes none; a poll is refused in a forum that does not
take them and with fewer than two choices; cleaning leaves no poll, choice or vote; the seeders
make the sticky threads and polls asked for, and give polls only to forums that take them.

For views and the activity log: views on a day are in the thread's count and logged on that day;
with no day they are spread from the thread's date to today and add up; those older than the forum
keeps are only in the count; a negative number, a day before the thread and a day in the future are
refused with nothing saved; replies do not disturb them; replies and reactions are logged on their
own dates; "top" over 30 and 7 days and "hot" each rank by the days the views were on; the seeder
gives each thread fewer than the last, and cleaning leaves no log row. Media items and resources are
not covered: the suite does not load the add-ons they belong to. By hand on 2026-12-20, on a forum
with both: 7 media items, 4 resources and 4 threads seeded with `views=1200`, each with its views in
its count and the same number in the log, from its own UTC date to today and under its own category
or forum; cleaned with every count back.

For widgets: a widget has its title phrase, its position and a compiled file, and no template;
an HTML widget has a template of its own holding its markup; a widget can be of another
definition, in several positions or none; a definition or position the forum does not have is
refused; cleaning leaves no row, phrase, template or compiled file; the seeder puts its widgets
in the position named. These tests stand in for one method of XenForo's style repository:
compiling a template empties the cached CSS with a `TRUNCATE`, which would commit the test's
transaction.

For bulk rows: a binary key survives being recorded and fits the column; members, guests and robots
are written in the numbers, networks and ranges asked for, with known robot names and view dates
inside the online window; a share can be put in one network, given IPv6 addresses or made stale;
a row already in the table is neither overwritten nor recorded nor cleaned; cleaning removes
exactly what was written and reports rows XenForo already pruned; keys longer than 100 bytes that
share their first 104 are each recorded whole and cleaned; a key past the column's width is refused
with nothing of its chunk recorded, and a bulk row whose key is refused is not written.
`phpstan/faker.stub` declares every `@method` Faker's `Generator` does and every public method of
the forum provider, with its signature, and gives every array in it a value type; `words()`,
`sentences()` and `paragraphs()` return a string when `$asText` is `true` and a list otherwise;
`catchPhrase()` and `bs()` are declared and return a string under the default locale, which has
no company provider of its own.

For the error log: no entry is dated inside the quiet period, whatever the span or the date asked
for, and the period can be lengthened but not shortened; each origin has the request state and
trace that mark it; each kind of fault has the file, message and trace a reader tells it by; a log
has faults that recur, covers many days and cleans away; the seeder names members only on page
views; whoever runs it is told, before anything is created, which active add-ons will report on
the entries.

For administrators and the admin log: an administrator has the record behind the flag, no
permissions unless named, and one the forum lacks is refused; cleaning leaves no record,
permission entry or member; an entry has an administrator, a route path, masked input, a packed
address and a date after its author registered; no entry is dated inside the quiet period; a log
has repeats alike in administrator, address, path and input, and markup in what was posted; the
empty path is written; entries are recorded under a name a later process can load; the seeder
says it makes administrators and names the add-ons that will report.

For permissions: a group writes flags and limits as the control panel does, and a permission the
forum lacks or a value it would not take is refused; a member given permissions holds them, stays
in the registered group and has a permission combination of their own; members given the same
permissions share one group and `make()` creates none; cleaning removes members, group and
entries, and after XenForo's job every permission table is back; the `User` seeder makes the
members it is asked for and refuses `permitted` without `permissions`. The tests found that only
deleting a group marks the styles changed, not creating one - wrong: they never run the work
XenForo puts off to the end of the request, and creating one does it there (found 2026-12-08).

For the moderator log: every entry's action is one XenForo has wording for, with each
parameter that wording names; dated inside the content's life, after its moderator joined and
outside the quiet period; the content's author, title and discussion as XenForo's handlers record
them; from the documentation ranges; every row recorded; threads, posts and members all covered;
a thread's history agrees with whether it is locked, stuck and visible now; no moderator log
entity is saved, checked by saving through the entity, which fails it; cleaning removes the
batch's rows and not a real moderator's written meanwhile; a table with a column no row could fill
is refused; the seeder makes its moderators, members and content.

For the job queue: failed jobs thrown from XenForo, a library it ships, an add-on's own code and a
runtime library the add-on ships, all real files, from outside the forum and with no file at all;
none from a test or a test library; recurring faults and many one-offs; every quoted credential
says it is made up; none dated within a day; none earlier than asked; a day cannot be asked for.
Queued jobs: years ahead, classes that do not exist, marked, manual and retrying as asked, nothing
due; the drain at the end of a run does not run one, checked by removing the skip, which fails
it; cleaning removes the batch's rows and not a real failure or job written meanwhile; the seeder
makes both and refuses `secrets` over 100. Checked on 2026-10-23 on the development forum through
`Hampel/AdminApi`'s job queue report: every location it tells apart appeared, nothing was due, no
error was logged, and the batch cleaned back to the forum's own one failure and two jobs.

For a member's history: changes by the member and by an administrator, each inside the member's
span, each field's old value the one before it left, the member ending with the last values, and
the dates spread rather than all at the moment of the run; a history of names from made-up names
to the member's own, each change following the last, the member not renamed and their last-change
dates set as XenForo sets them; a request awaiting approval in the queue and dated after the
changes, a rejected one with a moderator and a reason; a rejection by the spam check with its
reason at registration, and by a moderator after both had joined, logged in the change log as
that moderator; out of the approval queue either way; cleaning takes every row; the seeder makes
what it is asked for and nothing is refused at zero.

For IP logs: a member has one registration row at their registration date from their first
address, the logins asked for with the last at their last activity, administrator logins only
for an administrator (whichever order the two states are given in), account changes from XenForo's
own action names, every row inside the member's span and from their own addresses, all from the
documentation ranges; the run's JSON lists the addresses, the most used first; members share
addresses and some have several, checked with an address source that never repeats, so sharing by
chance cannot pass it; a thread's first post and each reply have a row dated with them and point
at it, a post not asked for has none, and nothing is logged against a thread; cleaning takes every
row, including those for posts by a member the batch did not make; both seeders write them only
when asked.

For the node tree: a category, a forum in it and a forum in that are made in one run, with
parents, depths and nested positions as the tree has them, both in the database and on the
entities the run goes on to use; threads go into a sub-forum, a guest sees them once XenForo's
rebuild has run, and a search forum goes into a category; `in()` takes a category's row for its
node and refuses an unsaved one; cleaning removes the tree and moves up a forum the run did not
make; `Default` puts every forum in a category, uses each category, gives each forum one or two
sub-forums and puts threads in them. Without the placement every nested node is refused with
XenForo's own "Please select a valid parent".

For node permissions: a group's entries on a forum are written as the control panel writes them,
flags and limits, and none globally; a permission no node can have, a global flag value, an unknown
permission, an unsaved node and content with no permissions of its own are each refused; members of
groups with different node permissions hold them and are in different combinations, a member in no
group keeps the forum's own once XenForo's rebuild has run; cleaning removes the entries with the
group; the Thread seeder puts every author in a group and gives as many combinations as groups, an
author still sees their own thread, and through `Default` each group is denied a different forum.

For user agents: the robot `robotFor()` names agrees with XenForo's own check on crawlers,
browsers and a command-line client; crawlers are all robots to the forum, Google's commonest; one
can be asked for by robot, and an unknown robot is refused; a browser is never a robot.

For API keys: a key acts as a member by default and is made after the member was; `for()` names
a member even when others are recycled; super user, guest and inactive kinds; scopes are written
as rows that go when the key is cleaned, and an unknown scope is refused; no mail is sent. On a
real forum the seeded keys were sent to the API: member, guest and super user keys were accepted
and the inactive one refused.

For warnings: a definition has its three phrases and cleaning removes them; a warning on a post
has the right member, moderator, title, points and dates, marks the post, raises the member's
points, and leaves the moderator log, conversations and alerts untouched; a warning past its expiry
is expired with its points taken back; `against()` and `custom()`; the forum's own definitions are
used when none are given; cleaning takes the points back and unmarks the post.

**Tests that save a prefix or a warning definition use a temporary code cache**
(`useTemporaryCodeCache()`), because that save recompiles a phrase group into a real file.

For the round trip: the real one, in a transaction, creates and removes a forum and reports no
table changed; a row left behind in a core table is a leak; differences are sorted into leaks,
other add-ons' tables and tables that move anyway; each outcome renders as the right row and exit
code.

**Those tests fake the job queue**, so they do not prove the drain - `seeder:validate` on a real
forum does. See *Needs a human*.

For the secrets declaration: it names this add-on only, declares no options because there are
none, claims the one `config.php` block, and fails when a setting is added to that block.

For uninstalling: the listener is registered for this add-on only; XenForo's own `preUninstall()`
and the control panel's uninstall action are both refused with the phrased reason, and both leave
the add-on active, not processing, with its listeners back in the cache - each fails if the reset
is taken out; and allows it once nothing is recorded;
`seeder:forget` discards records and leaves content.

`FrameworkHalfTest` fails if anything in the framework half references the add-on half.

`ErrorLogPrefixTest` fails if a call that writes to the server error log does not begin its
message with `Seeder: `. That test reads the source; the tests of a seeder that throws and of a
check that throws also assert the prefix on what was logged.

**Every test in a transaction stands in for XenForo's member statistics repository**, as well as
faking the data registry. Saving a new member empties the cached staff list, a row XenForo's own
cron rewrites every ten minutes, and a test holding it loses that race with error 1020. One test
asserts that creating a member leaves the table as it was.

## Needs a human

- **After building a release, unzip it and confirm `vendor/fakerphp/` is inside** and that
  `CLAUDE.md` and `TESTING.md` are not.
- **A disposable forum, before a release.** Install the built zip on a fresh XenForo with
  development off, switch seeding on, and run in order: `seeder:validate`, `seeder:run`, an
  uninstall (refused), `seeder:clean`, an uninstall (succeeds, and the record table is gone). Run
  `seeder:validate` once before installing Media Gallery and Resource Manager and once after, so
  both a forum without them and one with them are covered. Last run on 2026-11-29 from the 1.0.0b14
  zip, against XenForo, Media Gallery and Resource Manager 2.3.13 on PHP 8.3 and 2.3.0 on PHP 8.1:
  the round trip; `User` and `ModeratorLog` with what 1.0.0b4 added; `Thread` and `Default` with
  `permission_groups`, giving as many permission combinations as groups and one group to each forum;
  `Default` building a tree of categories, forums and sub-forums with threads in every one, each
  child inside its parent; `UserUpgrade` with `purchasable`, the profile still switched off; `Job`,
  its queued jobs neither run nor logging an error through a run of the queue, and none due;
  `ProfilePost`, with comments and status updates, in the news feed and on the profile page as a
  guest sees it, and nobody alerted; `votedByAll()` from another add-on's seeder, every member
  voting once; `User` with `registered=1`, and `registered()` and `withRequest()` from another
  add-on's seeder (see below); `User` with `moderators`, a super moderator record for each, and
  `moderator($forum)` from another add-on's seeder, a record for that forum alone; `SpamTrigger` and
  `EmailBounce`, every entry inside XenForo's 30 days, refused replies with no content, the
  registrations' members held or rejected and the hard-bounced members bouncing; `withTwoStep()`
  and `withPasskey()` on one member in either order, one set of backup codes each; a bulk factory
  from another add-on writing three keys of 118 bytes that share their first 104, each recorded
  whole and cleaned; the installed `phpstan/faker.stub` at PHPStan level 8, adding no error,
  typing the methods that return arrays, and typing `words(2, true)` and the like as a string; and
  `Thread`
  given a category as its forum, refused with no member made - no row, mail, alert or server error
  left, and the record table gone at the uninstall. Both
  runs had both add-ons installed throughout. A forum without them, their files never unzipped,
  was last covered on 2026-12-01 from the 1.0.0b15 zip, on 2.3.13 with PHP 8.3 and 2.3.0 Patch 2
  with PHP 8.1: `seeder:validate` clean bar the mail warning, 225 tables; `Resource` and `Media`
  refused, naming the add-on, with nothing created; `Default` run and cleaned; no server error,
  mail or alert. Every seeder was last run there on 2026-10-11. Repeated in part on
  2026-11-30 from the 1.0.0b15 zip, on the same two forums: the round trip, before and after a
  fresh install; `User` with `moderators`; `SpamTrigger` and `EmailBounce`; `registered()`,
  `valid()`, `moderator($forum)`, `withTwoStep()` and `withPasskey()` from another add-on's
  seeder; the long keys; the stub, now also typing `catchPhrase()` and `bs()` as a string; four
  guest pages; the refused uninstall, the clean and the uninstall. Repeated as on 2026-11-30 on
  2026-12-03 from the 1.0.0b16 zip, with `guests`, `album_comments`, `solved`, `votes` and
  `silent` added. **The guest pages of the 2026-11-30 run were not proved**: its script asked for
  `index.php?/forums/`, which XenForo answers with its invalid-route page, and counted that page
  as rendered. The earlier runs' scripts are lost, so whether they did the same is not known. On
  2026-12-03 the four pages and the three below were fetched by route, each 200 on its own
  template. Repeated the same day from the 1.0.0 zip on both forums, every page on its own
  template, the question showing its solution and the album its comments. On 2026-12-08 from the
  1.1.0 zip on both forums: the round trip after the upgrade and after a fresh install (266
  tables, clean bar the mail warning, the sample now making both category trees); the refused
  uninstall, the clean and the uninstall; `media/`, `resources/` and `forums/` as a guest, each
  on its own template; no server error, mail or alert. Not repeated: the seeders and checks
  listed above that 1.1.0 did not touch. The same again on 2026-12-20 from the 1.2.0 zip, on both
  forums, with the views below; not repeated: what 1.2.0 did not touch.
- **The upgrade, before a release.** On the same kind of forum, install the previous build's zip,
  seed a batch, then upgrade to the new zip by path. Check the output says `Importing add-on data`
  and not `All data imported`, that the batch is still listed, that no file is on disk that the new
  zip does not hold, and that the uninstall is still refused. Last run on 2026-12-20 to 1.2.0,
  from the published 1.1.0 on the two forums below, with the tagged zip itself: the real path, the
  files exactly the zip's, every PHP file linting, 1.1.0 refusing `views`, and its three batches
  cleaned after the upgrade. Before that, on 2026-12-08 to 1.1.0, from
  the published 1.0.0 on XenForo 2.3.13 with PHP 8.3 and on 2.3.0 Patch 2 with PHP 8.1: the real
  path, the files exactly the zip's, every PHP file linting on 8.1, 1.0.0 refusing `MediaTree` and
  ignoring `parent`, and its two batches cleaned after the upgrade. The zip proved differs from the
  tagged build only in Composer's record of the commit. Before that, on 2026-12-03 to 1.0.0: from
  the published 1.0.0b16 on XenForo 2.3.13 with PHP 8.3, and from the published 1.0.0b15 on 2.3.0
  Patch 2 with PHP 8.1. Three long keys recorded whole before the upgrade were cleaned after it. On
  2026-11-29, from 1.0.0b11 to 1.0.0b14, the record column went from 100 bytes to 1,024 at the
  upgrade and the stub arrived; three long keys it had recorded as one cut to 100 bytes were left by
  cleaning that batch after the upgrade, reported as already gone. A fresh install has 1,024.
- **A factory called from a script.** The suite injects the stream and fakes the error log, so
  only a real script shows the warning reaching both. Run a PHP file that starts XenForo and
  creates two payment profiles through `PaymentProfileFactory`: standard error should name the
  first, once, and the error log should hold one `Seeder: ` row. Last run on 2026-12-01, from the
  1.0.0b15 zip, on disposable forums: on 2.3.13 both; on 2.3.0 Patch 2 standard error only, because
  XenForo's own logger there throws on a script's empty request address and writes nothing. The
  same as on 2026-10-24 from the 1.0.0b10 zip.
- **Registration through the service, with a real extension of it.** On the same kind of forum,
  install an add-on that extends `User\RegistrationService::_save()` and writes a row from the
  request - Approval Queue Plus records the user agent and the Cloudflare country - then run
  `seeder:run User -p users=3 -p moderated=1 -p registered=1`, and a seeder in another namespace
  that calls `registered()` with an address, an agent and `HTTP_CF_IPCOUNTRY`, and
  `Context::withRequest()` both returning and throwing. Every member should have the add-on's row,
  from the values given where they were given, and a `register` IP row at that address; nothing
  mailed, alerted, queued for mail or awarded; the real request back afterwards; and cleaning
  should leave none of the add-on's rows. Last run in full on 2026-10-24 from the 1.0.0b10 zip
  with Approval Queue Plus 3.6.4, on both forums. The members' state follows the forum's effective
  setup: valid on 2.3.0 Patch 2, where the sandbox's `config.docker.php` switches email
  confirmation off, and awaiting confirmation on 2.3.13, where the same override did not take.
  On 2026-11-19, from the 1.0.0b12 zip with the same add-on, with email confirmation set off on
  the 2.3.0 Patch 2 forum and on on the 2.3.13 one: `valid()` with `registered()` from another
  add-on's seeder gave a valid member with the add-on's row on both, and `registered()` alone a
  valid member on the first and one awaiting confirmation on the second.
- **An uninstall from the admin control panel has not been clicked in a browser.** The suite
  dispatches the control panel's uninstall action and checks the refusal and the state it leaves,
  so what is unseen is only how the error is displayed.
- **`seeder:validate` on a forum with Resource Manager and Media Gallery installed** is the only
  check of resources and media. Besides its table counts, count the files under `data/xfmg`,
  `data/attachments` and `internal_data/attachments` before and after, and check no server error
  was logged: validate compares tables, not files. Count with `! -name index.html`: XenForo
  writes a 1-byte `index.html` into each directory under `data/` the first time it makes one, so
  the first validate on a new forum leaves six under `data/xfmg` that are XenForo's, not seeded
  content. Last done on 2026-12-01 from the 1.0.0b15 zip, with both added to the forums above
  (2.3.13; Media Gallery 2.3.0 Patch 2 and Resource Manager 2.3.0 on the older forum): clean bar
  the mail warning, 266 tables, no seeded file
  left, no server error, mail, alert or moderator log entry. For ratings, also read back each
  resource's rating count, sum and review count against its ratings, and check no alert was
  written. Stars on the rendered pages can only be seen on a forum without an add-on that
  hides them.
- **Resource discussion threads and media comments**, which the suite cannot reach either. Seed
  `Resource` with `discussions=1` and `Media` with `comments=3` as named batches and read back:
  each resource's `discussion_thread_id`, that thread's type (`resource`) and that its dates are
  the resource's; no row in `xf_thread_watch` for it; each item's comment count, last comment
  date and its category's count; and the news feed row of each comment dated as the comment is.
  Fetch a discussion thread, its resource and a media item as a guest. Last done on 2026-12-01
  from the 1.0.0b15 zip on the same two forums, with ratings and reviews: three resources, each
  thread of type `resource` dated as its resource and unwatched, rating count, sum and review
  count matching the rows; six comments on two items, counts, last dates and the category's count
  matching, every feed row dated as its comment; every resource, thread and media page 200 on its
  own template, bar the item in the private album, refused to a guest as it should be; no alert,
  moderator log or server error; cleaned with no row or file left.
- **Solutions and votes on the forum's own pages.** The suite proves the rows, the counts and the
  refusals, and that nobody is alerted; it cannot see a page. Seed `Thread` with
  `forum_type=question` and `solved=3`, and again with `forum_type=suggestion` and `votes=3`, as
  named batches; fetch a solved question and a suggestion with votes as a guest, and find the
  solution shown under the question and the score on the suggestion. First done on 2026-12-02 on
  the development forum, from the working tree: three solved questions, each answer by another
  author, visible, and counted once for its author; five votes on two of four suggestions, each
  thread's score and count matching its rows, none by its author or before it; both pages 200 on
  `thread_view_type_question` and `thread_view_type_suggestion`, the first with the solution
  highlighted, the second with its score and vote buttons; no alert, moderator log or server error;
  cleaned with every count back. On 2026-12-03 from the 1.0.0b16 zip on both disposable forums:
  two solved questions and every suggestion's votes adding up, none by its author; on 2.3.13 the
  question page 200 on `thread_view_type_question` with its solution, and the suggestion page with
  its score of 1 matching the thread's. On 2026-12-03 on the development forum, from a script
  recording into a named batch: three votes on one answer and a downvote on another, the question
  page 200 on `thread_view_type_question` as a guest, each answer showing its stored score, 3 and
  -1; cleaned with every count back. A script does not run the jobs a save queues, as `seeder:run`
  does: the new forum refused a guest until its manual permission rebuild was run.
- **Category trees and category permissions**, which the suite cannot reach either. Run
  `MediaTree` as a named batch and read back: every category inside its parent by `lft`, `rgt` and
  depth, the widest parent's children, the titles (how many distinct, the unfolded letters, the
  scripts), and the permission entries; then, as a guest, a member of each new group and a plain
  member, count the categories each can view and add media to. Clean, and compare counts and the
  files under `data/xfmg` with before. First done on 2026-12-08 on the development forum (XenForo
  and Media Gallery 2.3.14), from the working tree: 427 categories (`wide=100`, `mixed`) and then
  3,347 (`parents=140`, `leaves=2300`, `wide=900`) with nothing misplaced; the guest lost the
  hidden category's subtree, the denied group its parent's, and only the uploaders could add to the
  upload-only leaf; 3,347 made in 28 seconds and cleaned in 10, every count and file back. In a
  script rolled back after: resource categories three deep with a guest's `view` reset on the
  middle one, which a guest could not see below; `grantingOn()` with a media category, described
  as `xfmg_category_permissions`; the three refusals. On 2026-12-08 from the 1.1.0 zip on both
  disposable forums, upgraded from the published 1.0.0: `MediaTree` with 136 categories (`wide=40`,
  `mixed`, two denied parents, two upload-only leaves), nothing misplaced, a guest seeing 106 or
  105, the denied group 116 or 117, only the uploaders adding to the two leaves; `Resource` with
  `parent` and `hidden`, both categories inside the parent and none visible to a guest; as a guest,
  a container category and a media category 200 on their own templates, the hidden category and
  the hidden resource categories 403 on `login`; cleaned with every count back. Not done: the
  per-visitor views on a rendered page, as a logged-in member.
- **Views, and what is trending on a page**, which the suite cannot reach for media and resources.
  From another add-on's seeder, give threads, a media item and a resource views on known days and
  add `trending_content` widgets to the forum list; view the page, run the job queue and view it
  again. Done on 2026-12-20 from the 1.2.0 zip on 2.3.0 Patch 2 with PHP 8.1 and 2.3.13 with
  PHP 8.3: three threads, a media item and a resource in the right order as a guest for "top"
  over 30 and 7 days and for "hot", each order different. `views=1200` on `Thread`, `Media` and
  `Resource` read back with the count and the log agreeing, less what was older than 30 days.
  Cleaned with every count back, the activity log's included. **Delete the rows of
  `xf_trending_result` before doing it twice**, on a forum that can be thrown away: XenForo uses a
  result for 15 minutes, and one naming content since cleaned shows an empty widget.
- **Comments on an album**, which the suite cannot reach either. Seed `Media` with
  `album_comments=3` as a named batch and read back the album's comment count, last comment date,
  id and name, each comment dated after the album and in order, and a news feed row dated as each
  comment is; fetch the album as a guest and find each comment. For an album in a category, the
  category's count moves too, and `moderated()` puts the comment in the approval queue. First done
  on 2026-12-02 on the development forum (Media Gallery active), from the working tree: three
  comments on a public album, every value above matching, the album page 200 on `xfmg_album_view`
  with all three shown; in a script rolled back after, two comments on an album in a category
  counted on both, and a moderated one on a new public album queued; no alert, mail or server
  error from it; cleaned with every count back and no file left. On 2026-12-03 from the 1.0.0b16
  zip on both disposable forums: two comments on each of two albums, counted on each; on 2.3.13
  the album page 200 on `xfmg_album_view` with both comments shown.
- **A rating made before registering, in the approval queue**, which the suite cannot reach
  either. Seed `Resource` with `guests=2` as a named batch and read back each `xf_pre_reg_action`
  row: the Resource Manager's action class, the resource, a member awaiting approval with an
  approval queue row at their registration date, the action dated a few minutes before it and
  inside XenForo's 21 days, and the rating and review in the action data. Render each member's
  approval queue entry through its handler, or open the approval queue in a browser, and the
  rating is shown with its stars. First done on 2026-12-02 on the development forum (Resource
  Manager active), from the working tree: four actions as above on two resources, each rendered
  as XenForo's *Pre-registration action* with the review; no stars there, because
  `Hampel/HideResourceRatings` comments that macro out of the template, and the stock template
  takes its stars from the stored rating; no alert, mail or server error; cleaned to the counts
  before. The same day, in a script inside a transaction rolled back after: `guest()` with no
  member and a 16-character key, `for($member)` using that member and dated before they
  registered, `anonymous()` stored, a second action for the same member refused, six stars
  refused. On 2026-12-03 from the 1.0.0b16 zip on both disposable forums, neither with that
  add-on: four actions for four members awaiting approval, each with an approval queue row;
  cleaned to the counts. The same day `Hampel/HideResourceRatings` compared the approval queue
  page, from both zips on 2.3.13 / PHP 8.3 with an administrator signed in and `guests=2`: eight
  *Pre-registration action* entries, the stars hidden with that add-on on and shown with it off,
  no alert or mail. **Approving the member**, on 2026-12-03 in a 2.3.13 / PHP 8.3 sandbox from
  the 1.0.0b16 zip, through the approval queue's own handler as an administrator: **with XenForo's
  default `preRegAction` option, which is off, approving deletes the held rating and makes
  nothing** - no rating and no alert. With it on, each became a visible five-star review dated at
  the approval, the resource's counts moved, and the author and the new member were each alerted.
  **Cleaning that batch then left both ratings and their news feed rows**: Resource Manager 2.3.13
  deletes a resource's ratings by matching their ids against `resource_version_id`, so a rating
  Seeder did not record survives its resource. Seeder's own ratings are recorded and removed one
  by one, so they are not affected. **Both handled in 1.0.0b17**, proved the same day from a b17
  zip in the same kind of sandbox: `guests` with the option off printed its notice, and with it on
  did not; two members approved with the option on, their ratings made and alerted, and cleaning
  the batch removed both ratings, the alerts and the news feed rows, every count back.
- **"No alert after seeding" holds for the seed, not for the forum afterwards.** XenForo's
  trophy cron alerts a member who reaches a trophy, and a seeded member's first post can do that
  once the job queue has run. That alert is XenForo's, goes to the seeded member and is removed
  with them. Count alerts before the queue runs, or leave out the `trophy` content type.
- **`seeder:validate` on a real forum, with the queue live**, after any change to a factory or to
  cleaning. It is the only check that runs with every add-on loaded and jobs really running, and
  it is what found the permission-cache leak. Last run on 2026-12-01 with 1.0.0b15, every add-on
  of the development forum loaded: clean, 296 tables, no server error, mail, alert, moderator log
  entry or job left. Of its warnings about other add-ons' tables, one is a row that stays:
  `Hampel/UserAudit` copies each login saved to XenForo's IP log into a table of its own, and
  keeps a member's copies when the member is deleted, so cleaning left 205 rows belonging to no
  member.
- **That a seeded error log really does stay out of a chat channel.** Only the dates were checked,
  against the rule the poller on the development forum uses; the poller itself was not run.
- **`AlbumFactory::in()`**, which no seeder uses. Run by hand on 2026-10-12 with Media Gallery
  2.3.5: an album in a new album category and one in a given category, a media item in the
  second, each page 200 to a guest once the run's jobs had drained, cleaned with no row or file
  left. Repeated on 2026-12-01 from the 1.0.0b15 zip, from a seeder in another add-on's
  namespace, on 2.3.13 and on 2.3.0 Patch 2, with the same result: both albums inheriting their
  category's privacy, the counts on both categories right, no server error, mail or alert.
- **A seeded administrator in the admin control panel.** The record, the flag and the permission
  entries were read back; nobody has signed in as one, or looked at a seeded log on XenForo's
  admin log page.
- **Permissions from another add-on, seen on a page.** On the development forum members were
  given `Hampel/HideAdverts`' permission and that add-on's own check read it, with every add-on
  loaded; nobody has signed in as one and looked at a page.
- **A seeded moderator in the admin control panel's moderator list**, and seeded spam trigger and
  email bounce logs on XenForo's log pages. Each was read back through XenForo's entities, and the
  spam trigger log's details rendered in XenForo's words; no page has been fetched or looked at.
- **A seeded moderator log on XenForo's moderator log page.** Each entry was read back through
  XenForo's entity and its wording rendered. On 2026-10-15, in a sandbox on XenForo 2.3.13 from
  the 1.0.0b4 zip, the log's list (paged) and two single entries were fetched over HTTP as a super
  administrator: 200, rows present, no template or PHP error. Nobody has looked at them in a
  browser, or at a thread's moderator actions.
- **A seeded member's history in the admin control panel.** Read back on the development forum,
  and on 2026-10-15 in the same sandbox a member's change log tab and the username change log
  were fetched over HTTP: 200, rows present, no error. Nobody has looked at them or at the
  approval queue in a browser, or approved or rejected the seeded request there.
- **Seeded node permissions in the admin control panel.** Each member's view of each seeded
  thread was checked through XenForo's own `canView()` on the development forum; nobody has looked
  at a forum's permissions page or browsed as such a member.
- **A seeded IP log in the admin control panel.** Read back on the development forum, and on
  2026-10-15 in the same sandbox a member's IP list (on one address, and on three) and the member
  list for an address two members share were fetched over HTTP: 200, rows present, no error. An
  add-on that reads the IP log showed every seeded row. Nobody has looked at those pages in a
  browser, or at a post's IP.
- **`crawlerUserAgent()` with an add-on that extends the robot list.** Checked on 2026-12-01 on
  the development forum with `Hampel/KnownBots` 6.3.3, whose list has 1,669 entries and which also
  matches by pattern, through its own check with storing off. Of Seeder's 20 crawlers it took 19
  for the robot `robotFor()` named, and the twentieth for none, as `robotFor()` did; 500 of each
  of `crawlerUserAgent()` and `browserUserAgent()` were all taken and none taken respectively.
  Robot keys are the list's: there `crawlerUserAgent('google')` is refused, the key being
  `googlebot`, and `bing` is still `bing`.
- **A purchasable upgrade on the account upgrades page, in a browser.** Seed `UserUpgrade` with
  `purchasable=1`, sign in as one of its members, and open the account upgrades page: the upgrade
  should be in the list to buy, with its button, and choosing it should stop at the payment
  profile with nothing bought. Checked on 2026-10-23 only through XenForo's repository, as a
  member and as a guest, and through its purchase check; never on the page.
- **`seeder:run UserUpgrade -p hooks=1` on a forum with an add-on that hooks upgrades.** Not run:
  on the development forum the one such add-on has no API key, and its jobs would only fail.
- **`seeder:run User -p registered=1` with an add-on whose extension sends what it learns out of
  the forum.** The one run so far was with an extension that only writes a row of its own.
- **The declared floor, before a release that changes a factory.** A disposable forum at XenForo
  2.3.0 on PHP 8.1, with the 2.3.0 Media Gallery and Resource Manager: lint the zip's PHP there,
  then the same sequence as above. Last run on 2026-10-24 at 2.3.0 Patch 2 and PHP 8.1, from the
  1.0.0b10 zip. Its first run found two defects that 2.3.12 and 2.3.13 do not show; the run from a
  zip built with both fixed was clean.
- The commands have run on XenForo 2.3 only.
