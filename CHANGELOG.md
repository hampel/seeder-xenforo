# CHANGELOG

## 1.2.0 (2026-12-20)

- views: `viewed($views, $date)` on `ThreadFactory`, `MediaFactory` and `ResourceFactory`, and
  `views` on the `Thread`, `Media` and `Resource` seeders. They are in the content's own count and
  in XenForo's content activity log, on the day given or spread over the content's life, so
  trending content has something to rank
- the README said seeded activity is always logged as today's. Replies, reactions and votes are
  logged on their own dates, and always were

## 1.1.0 (2026-12-08)

- Media Gallery and Resource Manager categories inside other categories:
  `MediaCategoryFactory::in()` and `container()`, and `ResourceCategoryFactory::in()`. A parent
  made in the same run is placed in the tree before its children are saved
- category permissions: `UserGroupFactory::grantingOn()` takes a media or resource category as
  well as a node, and `permitting()` on either category factory sets what any user group may do
  in the category, guests included
- the `MediaTree` seeder: a gallery category tree as large as asked, with a very wide parent,
  container or media parents, titles for testing search, and categories some groups and guests
  cannot view or add to
- `parent` and `hidden` on the `Resource` seeder
- cleaning a large category tree takes seconds rather than minutes: XenForo's rebuild of the tree
  now runs once after a run of category removals, not after each

## 1.0.0 (2026-12-03)

First release.

- `seeder:run` fills a forum with test content from seeders and factories, with Faker: members,
  forums, threads and replies with prefixes, tags, attachments and reactions, featured threads,
  moderated and deleted content, conversations, custom user fields, user upgrades, warnings, API
  keys, who is online, and the server error log
- forums can be of any type - article, question, suggestion - with threads of that type, and
  search forums list the threads of the forums they are given
- threads can be sticky and can have a poll with votes, and a forum can be told which other
  types of thread it takes
- Resource Manager resources and Media Gallery items, where those add-ons are installed;
  resources can be rated, reviewed and featured and can have discussion threads, and media
  items can have comments
- members can be given other ways into their account (a connected account, two-step
  verification, a passkey, a remember key, a pending confirmation) and activity without content
- members awaiting approval are in the approval queue at the date they registered, so a seeded
  queue has an order
- members can be banned, permanently or until a date, with the ban record XenForo keeps, and
  can be in the state XenForo gives a member whose mail bounced
- members can be made without a password, as XenForo makes one who registers through a connected
  account, or with no authentication record at all
- members can be administrators, with the administrator record XenForo keeps and whichever
  administrator permissions are named
- admin log entries, by seeded administrators, with the repeats a real log has
- members can hold permissions, through a user group made to grant them; user groups can be made
  on their own with the permissions they grant
- members can have a history: changes to their account in XenForo's change log, by themselves and
  by an administrator; earlier names, with a later request awaiting approval or rejected; and a
  registration rejected by the spam check or by a moderator
- categories, and forums inside categories and inside other forums, made in one run; the
  `Default` seeder can build a tree of them
- user groups can have permissions on a forum, and the thread seeders can spread their authors
  across groups that do, so members fall into several permission combinations
- a node made in a run can now be the parent of another; a forum given a parent made earlier in
  the same run was refused with "Please select a valid parent"
- a `forum` parameter naming a node that is not a forum stops the run before anything is made,
  and says what the node is
- user upgrades can be offered for sale, and still cannot be bought: the payment profile they
  name is switched off
- a factory used outside `seeder:run` - from a script, say - says once, in the server error log
  and on standard error, that what it makes is in no batch and cannot be cleaned
- failed jobs, with recurring faults and one-offs thrown from XenForo, add-ons, their libraries
  and outside the forum, some quoting a made-up credential; and jobs waiting in the queue, by hand
  or retrying, that will never run
- profile posts between members, status updates and comments on them, none of which alerts
  anyone
- every member given to a poll can be made to vote, for a check that needs to know who voted
- members can register through XenForo's registration service, as an opt-in, so that another
  add-on's extension of it runs for them; XenForo mails and alerts nobody
- a registered member can be made valid with `valid()` whatever the forum's registration setup
- `moderator()` makes a moderator with the moderator record behind the flag, of every forum or of
  one, and every moderator Seeder makes for itself is one
- spam trigger log entries about registrations and messages held or refused, and email bounce
  log entries - hard and soft bounces, automatic replies and delays - each with its delivery report
- `Context::withRequest()` runs a factory's code on a request made from given server values, for
  code that reads the visitor's address, user agent or headers
- moderator log entries about members' threads, replies and accounts, in XenForo's own words,
  written so that nothing that reacts to a moderator action sees them
- members can have an IP log - registering, logins, logins to the admin control panel and changes
  to the account - and threads and replies can log the address they were posted from, all from
  addresses in the ranges set aside for documentation that some members share
- Faker can give a real crawler's user agent that the forum takes for a robot, a browser's that
  it does not, and the robot the forum takes any user agent for
- widgets, with a title, in any widget position; cleaning one also deletes the compiled file
  XenForo leaves behind
- everything created is recorded in a batch: `seeder:list` shows the batches, `seeder:clean`
  removes one and `seeder:forget` keeps the content and discards the record
- content is dated across a span of time and not all at the moment it was made, and a run given
  a `--seed` produces the same content again
- a parameter no seeder asks for fails the run and is named, so a mistyped one is not silently
  dropped
- nothing a seeded entity does leaves the forum: no mail, alerts, push notifications, webhooks or
  moderator log entries
- nothing runs until `$config['hampelSeeder']['enabled'] = true;` is in `config.php`
- `seeder:config` reports the settings and `seeder:validate` checks them, then seeds a sample and
  removes it and compares every table before and after
- uninstalling is refused while a batch is recorded, so seeded content is never left with no way
  to remove it
- other add-ons can ship their own seeders and factories built on `AbstractSeeder`,
  `AbstractFactory` and `AbstractBulkFactory`
- a row written by a bulk factory is recorded with its whole key, up to 1,024 bytes, so
  `seeder:clean` finds it again; a longer key stops the run before the row is written
- `phpstan/faker.stub` declares the methods Seeder adds to Faker, for PHPStan in an add-on whose
  seeders call them, with a value type on every array so it adds no error at any level, and
  `words()`, `sentences()` and `paragraphs()` typed as a string when asked for text, and
  `catchPhrase()` and `bs()`, which work under the default locale
- a rating made by a guest before registering, held for a new member awaiting approval and shown
  with them in the approval queue: `PreRegRatingFactory`, and `guests` on the `Resource` seeder,
  which says so when the forum's `preRegAction` option is off and approving would make nothing
- cleaning a resource also removes ratings Seeder did not make, such as one completed by
  approving a member, which the Resource Manager would leave behind when the resource goes
- comments on a Media Gallery album: `MediaCommentFactory::onAlbum()`, and `album_comments` on the
  `Media` seeder
- solutions to questions and votes on suggestions and answers: `PostFactory::solution()`,
  `ContentVoteFactory`, and `solved` and `votes` on the `Thread` seeder
- conversation recipients who never reply and never read it: `ConversationFactory::silent()`, and
  `silent` on the `Conversation` seeder
