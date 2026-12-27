ChangeLog
=========

5.0.0 (2026-07-07)
------------------
* #767 Drop PHP 7.4 8.0 8.1 and support PHP 8.2 and up (@phil-davis)
* #769 fix: minor code fixes (@phil-davis)
* #586 PHP types (@tcitworld @phil-davis)

This major release v5 declares function parameter and return types across the
codebase. Users will need to be careful to call functions/methods with the
correct types.

Support for PHP below 8.2 has been dropped.
This release supports PHP 8.2 and up.

4.6.1 (2026-07-07)
------------------
* #776 fix: preserve UTC 'Z' indicator in Period JSON serialization (@bastien-roucaries @guimard @phil-davis)

4.6.0 (2026-05-31)
------------------
* #718 feat(VCard): add getByTypes method (@JimKnoxx)
* #756 fix: Update deprecated timezone names (@ralflang)

4.5.9 (2026-05-31)
------------------
* #759 fix(itip): handle null old calendar/event (@ChristophWurst)

4.5.8 (2026-01-12)
------------------

* #721: Fix variable scope (@KristofferFM)
* #723: Broker shouldn't add EXDATE property with floating timezone (@KristofferFM)
* #726: Improved check on property name (@KristofferFM)
* #727: Improve error checks in Mimedir parser (@KristofferFM)
* #728: Removing attendee from scheduled recurring event should generate an EXDATE property (@KristofferFM)
* #735: use RDATE in time range check and use all instances (@SebastianKrupinski)
* #743: send participation reply on fresh event (@SebastianKrupinski)

4.5.7 (2025-04-17)
------------------

* #618: Add new exchangetimezone 'Amsterdam, Berlin, Bern, Rom, Stockholm, Wien' (@chr-is)
* #674: Allow unknown value data types for VALUE (@heiglandreas)
* #707: add phpdoc return types for arrayaccess methods (@smhg)

4.5.6 (2024-10-14)
------------------

* #662: add PHP 8.4 to CI (@phil-davis)
* #669: fix: check if event status was changed to cancelled and generate appropriate message (@SebastianKrupinski)
* #673: Fix Implicitly marking parameter $param as nullable is deprecated (@cedric-anne)
* #675: refactor: Replace dirname(__FILE__) with __DIR__ (@ChristophWurst)
* #692: Throw InvalidDataException when RRule is invalid (@mathroc)

4.5.5 (2024-07-02)
------------------

* #632: Add PHP 8.3 to CI (@phil-davis)
* #649: add lineIndex and lineString properties to a Property Node (@JohnRDOrazio)
* #652: ITip\Broker: handle timezones in replies to exception events (@gharlan)
* #654: chore: stop exporting php-cs-fixer config (@phil-davis)
* #656: Yearly rrule compliance by the iterator (@kroky)
* #658: throw ParseException when null input is provided (@phil-davis)
* #653: Handle summer time jumps in event recurrences (@phil-davis)

4.5.4 (2023-11-09)
------------------

* #619: fixed issue: Undefined index: plusminus (@sash04ek)
* #622: Create Issue467Test.php for 619 (@sash04ek)
* #623: docs: fix type definition for oldCalendar (@kesselb)

4.5.3 (2023-01-22)
------------------

* #607: Apply 'Support sabre/xml v4' and needed code changes to 4.5 branch (@phil-davis)

4.5.2 (2023-01-20)
------------------

* #603: Support sabre/xml v4 (@gharlan)

4.5.1 (2022-10-09)
------------------

* #597: Remove utf8_encode to easily support PHP 8.2 (@phil-davis)

4.5.0 (2022-08-17)
------------------

* #579: Update .gitattributes (@cedric-anne)
* #561: PHP 8.1 deprecated support for null values in its APIs (@mstilkerich)
* #571: Fully ignore invalid lines (@heiglandreas)
* #564: Fix infinite loop caused by yearly with bySetPos (@liurxliu)
* #567: Endless loop problem in RRuleIterator::nextDaily (@KristofferFM)
* #466: Add support for MEMBER in a VCard (@sash04ek)
* #559: Handle Vobjects without closing tag (@sash04ek)
* #582: Fix bug in by year day (@KAYLukas)

4.4.3 (2022-07-15)
------------------

* #577: Ignore multiple same parameter-values (@heiglandreas)

4.4.2 (2022-06-24)
------------------

* #565: lowercase mailto:-addresses in getNormalizedValue() (@pk1234)
* #568: Add NICKNAME fallback for VCards without FNs (@Evengard)
* #573: Component/select: Before uppercasing $child->group, make sure it isn't null (@algernon)
* #575: Fix encoding detection on PHP 8.1 (@come-nc)

4.4.1 (2021-12-07)
------------------

 #557: Fix Iterator method signatures and avoid passing null as separator for implode (PHP 8.1 support) (@come-nc)

4.4.0 (2021-11-15)
------------------

 #548: Allow easier extension of the timezone guessing (@heiglandreas)

4.3.8 (2021-11-14)
------------------

* #538: fix EventIterator returns wrong end endTime (@floerke)
* #541: Reordering of the attendees is not a significant change (@floerke)
* #543: Reordering of vevent is not a significant change (@floerke)

4.3.7 (2021-11-04)
------------------

* #551: version bump that was missed in 4.3.6 (@phil-davis)

4.3.6 (2021-11-04)
------------------

* #544: Fix deprecated usages and return types on PHP 8.1 (@cedric-anne)

4.3.5 (2021-02-12)
------------------

* #523: Fix setting properties with group assignment (@mstilkerich)
* #532: Make use of until parameter in nextMonthly function (@jaircuevajunior)

4.3.4 (2021-02-04)
------------------

* #529: Reassign modified date in yearly rrule (@laoneo)
* #525: Add .gitattributes to reduce package size (@fezfez)

4.3.3 (2020-11-09)
------------------

* #519: Remove US/Pacific-New obsolete timezone (@phil-davis)

4.3.2 (2020-10-03)
------------------

* #513: Added Support for PHP 8.0 (@phil-davis)

4.3.1 (2020-07-13)
------------------

* #510: Fix an incomplete phpdoc type annotation (@mstilkerich)
* #505: Refactor unit test code for phpunit9 (@phil-davis)
* #500: Standardize CI (@phil-davis)
* #496: CI tooling changes (@JeroenVanOort)

4.3.0 (2020-01-31)
------------------

* Added support for PHP 7.4, dropped support for PHP 7.0 (@phil-davis)
* #487: Added phpstan coverage, updated testsuite for phpunit8 (@phil-davis, @JeroenVanOort)
* #495: refactored maps to use ::class notation (@JeroenVanOort)

4.2.2 (2020-01-14)
------------------

* #465: Add TZ in iTip REPLY iTip messages
* #486: Add PHONE-NUMBER value type (used for TEL in vCard 3.0)

4.2.1 (2019-12-18)
------------------

* #469, #451: fix compat with php 7.4
* #443: prevent running in indefinite loop
* #449: Preventing creating a component for a root document
* #450: Fix parse with option Forgiving with trailing equal
* #459: fixed typo in VCalendar which resulting in usage of the wrong TimeZone
* #462: Broker::parseEventForOrganizer copies DTSTAMP from $eventInfo that causes broken scheduling

4.2.0 (2019-02-19)
------------------

* #432: DTSTAMP must be specified in UTC
* #435: ORGANIZER e-mail address are case-insensitive
* #441: Repairing BASE64 encoded vCard version 3

4.2.0-alpha1 (2018-09-26)
-------------------------

* #412: Broker: add timezone to CANCEL messages
* #424: Support php7.3

4.1.6 (2018-04-20)
------------------

* #406, #407, #408, #409: Another round of performance improvements in serialization of properties (@gharlan, @staabm)
* #410: Fixes in iTip for handling `BYDAY=SA,SO` (@gharlan)
* #381: Fixes in iTip handling of `SCHEDULE-FORCE-SEND` (@alecpl)

4.1.5 (2018-03-08)
------------------

* #404: Serialization: Performance boost for long properties (@gharlan)

4.1.4 (2017-12-22)
------------------

* #383: Fix possible infinite loop in RRuleIterator, when the RRule FREQ
  is YEARLY and it uses BYYEARDAY only (@mvdnes).
* #392: Improved significant change detection. This should reduce the number of
  unneeded update emails in scheduling systems. (@alecpl).
* #395: Removed `Canada/East-Saskatchewan` timezone, as it got removed
  from PHP as well. (@remicollet).


4.1.3 (2017-10-18)
------------------

* #363: Repair script and de-duplicate properties that are only allowed once,
  but appear more than once. (@ddolcimascolo).
* #377: Added Pacific Time (US & Canada) as exchange timezone
* #384: Added fallback for VCards without `FN`


4.1.2 (2016-12-15)
------------------

* #340: Support for `BYYEARDAY` recurrence when `FREQ=YEARLY`. (@PHPGangsta)
* #341: Support for `BYWEEKNO` recurrence when `FREQ=YEARLY`. (@PHPGangsta)
* Updated to the latest windows timezone data mappings.
* #344: Auto-detecting more Outlook 365-generated timezone identifiers.
  (@jpirkey)
* #348: `FreeBusyGenerator` can now accept streams.
* Support sabre/xml 1.5 and 2.0.
* #355: Support `DateTimeInterface` in more places where only `DateTime` was
  supported. (@gharlan).
* #351: Fixing an inclusive/exclusive problem with `isInTimeRange` and
  `fastForward` with all-day events. (@strokyl, thanks you are brilliant).


4.1.1 (2016-07-15)
------------------

* #327: Throwing `InvalidDataException` in more cases where invalid iCalendar
  dates and times were provided. (@rsto)
* #331: Fix dealing with multiple overridden instances falling on the same
  date/time (@afedyk-sugarcrm).
* #333: Fix endless loop on invalid `BYMONTH` values in recurrence.
  (@PHPGangsta)
* #339: Fixed a few `validate()` results when repair is off. (@PHPGangsta)
* #338: Stripping invalid `BYMONTH=` rules during `validate()` (@PHPGangsta)
* #336: Fix incorrect `BYSECOND=` validation. (@PHPGangsta)


4.1.0 (2016-04-06)
------------------

* #309: When expanding recurring events, the first event should also have a
  `RECURRENCE-ID` property.
* #306: iTip REPLYs to the first instance of a recurring event was not handled
  correctly.
* Slightly better error message during validation of `N` and `ADR` properties.
* #312: Correctly extracting timezone in the iTip broker, even when we don't
  have a master event. (@vkomrakov-sugar).
* When validating a component's property that must appear once and which could
  automatically be repaired, make sure we report the change as 'repaired'.
* Added a PHPUnitAssertions trait. This trait makes it easy to compare two
  vcards or iCalendar objects semantically.
* Better error message when parsing objects with an invalid `VALUE` parameter.


4.0.3 (2016-03-12)
------------------

* #300: Added `VCard::getByType()` to quickly get a property with a specific
  `TYPE` parameter. (@kbond)
* #302: `UNTIL` was not encoded correctly when converting to jCal.
  (@GrahamLinagora)
* #303: `COUNT` is now encoded as an int in jCal instead of a string. (@strokyl)
* #295: `RRULE` now has more validation and repair rules.


4.0.2 (2016-01-11)
------------------

* #288: Only decode `CHARSET` if we're reading vCard 2.1. If it appears
  in any other document, we must ignore it.


4.0.1 (2016-01-04)
------------------

* #284: When generating `CANCEL` iTip messages, we now include `DTEND`.
  (@kewisch)


4.0.0 (2015-12-11)
------------------

* #274: When creating new vCards, the default vCard version is now 4.0.
* #275: `VEVENT`, `VTODO` and `VCARD` now automatically get a `UID` and
  `DTSTAMP` property if this was not already specified.
* `ParseException` now extends `\Exception`.
* `Sabre\VObject\Reader::read` now has a `$charset` argument.
* #272: `Sabre\VObject\Recur\EventIterator::$maxInstances` is now
  `Sabre\VObject\Settings::$maxRecurrences` and is also honored by the
  FreeBusyGenerator.
* #278: `expand()` did not work correctly on events with sub-components.


4.0.0-beta1 (2015-12-02)
------------------------

* #258: Support for expanding events that use `RDATE`. (@jabdoa2)
* #258: Correctly support TZID for events that use `RDATE`. (@jabdoa2)
* #240: `Component\VCalendar::expand()` now returns a new expanded `VCalendar`
  object, instead of editing the existing `VCalendar` in-place. This is a BC
  break.
* #265: Using the new `InvalidDataException` in place of
  `InvalidArgumentException` and `LogicException` in all places where we fail
  because there was something wrong with input data.
* #227: Always add `VALUE=URI` to `PHOTO` properties.
* #235: Always add `VALUE=URI` to `URL` properties.
* It's now possible to override which class is used instead of
  `Component\VCalendar` or `Component\VCard` during parsing.
* #263: Lots of small cleanups. (@jakobsack)
* #220: Automatically stop recurring after 3500 recurrences.
* #41: Allow user to set different encoding than UTF-8 when decoding vCards.
* #41: Support the `ENCODING` parameter from vCard 2.1.
  Both ISO-8859-1 and Windows-1252 are currently supported.
* #185: Fix encoding/decoding of `TIME` values in jCal/jCard.


4.0.0-alpha2 (2015-09-04)
-------------------------

* Updated windows timezone file to support new mexican timezone.
* #239: Added a `BirthdayCalendarGenerator`. (@DominikTo)
* #250: `isInTimeRange()` now considers the timezone for floating dates and
  times. (@armin-hackmann)
* Added a duplicate vcard merging tool for the command line.
* #253: `isInTimeRange()` now correctly handles events that throw the
  `NoInstancesException` exception. (@migrax, @DominikTo)
* #254: The parser threw an `E_NOTICE` for certain invalid objects. It now
  correctly throws a `ParseException`.


4.0.0-alpha1 (2015-07-17)
-------------------------

* sabre/vobject now requires PHP 5.5.
* #244: PHP7 support.
* Lots of speedups and reduced memory usage!
* #160: Support for xCal a.k.a. RFC6321! (@Hywan)
* #192: Support for xCard a.k.a. RFC6351! (@Hywan)
* #139: We now accept `DateTimeInterface` wherever it accepted `DateTime`
   before in arguments. This means that either `DateTime` or
  `DateTimeImmutable` may be used everywhere.
* #242: Full support for the `VAVAILABILITY` component, and calculating
  `VFREEBUSY` based on `VAVAILABILITY` data.
* #186: Fixing conversion of `UTC-OFFSET` properties when going back and
  forward between jCal and iCalendar.
* Properties, Components and Parameters now implement PHP's `JsonSerializable`
  interface.
* #139: We now _always_ return `DateTimeImmutable` from any method. This could
  potentially have big implications if you manipulate Date objects anywhere.
* #161: Simplified `ElementList` by extending `ArrayIterator`.
* Removed `RecurrenceIterator` (use Recur\EventIterator instead).
* Now using php-cs-fixer to automatically enforce and correct CS.
* #233: The `+00:00` timezone is now recognized as UTC. (@c960657)
* #237: Added a `destroy()` method to all documents. This method breaks any
  circular references, allowing PHP to free up memory.
* #197: Made accessing properties and objects by their name a lot faster. This
  especially helps objects that have a lot of sub-components or properties,
  such as large iCalendar objects.
* #197: The `$children` property on components has been changed from `public`
  to `protected`. Use the `children()` method instead to get a flat list of
  objects.
* #244: The `Float` and `Integer` classes have been renamed to `FloatValue`
  and `IntegerValue` to allow PHP 7 compatibility.


3.5.3 (2016-10-06)
------------------

* #331: Fix dealing with multiple overridden instances falling on the same
  date/time (@afedyk-sugarcrm).


3.5.2 (2016-04-24)
-----------------

* #312: Backported a fix related to iTip processing of events with timezones,
  without a master event.


3.5.1 (2016-04-06)
------------------

* #309: When expanding recurring events, the first event should also have a
  `RECURRENCE-ID` property.
* #306: iTip REPLYs to the first instance of a recurring event was not handled
  correctly.


3.5.0 (2016-01-11)
------------------

* This release supports PHP 7, contrary to 3.4.x versions.
* BC Break: `Sabre\VObject\Property\Float` has been renamed to
  `Sabre\VObject\Property\FloatValue`.
* BC Break: `Sabre\VObject\Property\Integer` has been renamed to
  `Sabre\VObject\Property\IntegerValue`.


3.4.9 (2016-01-11)
------------------

* This package now specifies in composer.json that it does not support PHP 7.
  For PHP 7, use version 3.5.x or 4.x.


3.4.8 (2016-01-04)
------------------

* #284: When generating `CANCEL` iTip messages, we now include `DTEND`.
  (@kewisch).


3.4.7 (2015-09-05)
------------------

* #253: Handle `isInTimeRange` for recurring events that have 0 valid
  instances. (@DominikTo, @migrax).


3.4.6 (2015-08-06)
------------------

* #250: Recurring all-day events are incorrectly included in time range
  requests when not using UTC in the time range. (@armin-hackmann)


3.4.5 (2015-06-02)
------------------

* #229: Converting vcards from 3.0 to 4.0 that contained a `LANG` property
  would throw an error.


3.4.4 (2015-05-27)
------------------

* #228: Fixed a 'party crasher' bug in the iTip broker. This would break
  scheduling in some cases.


3.4.3 (2015-05-19)
------------------

* #219: Corrected validation of `EXDATE` properties with more than one value.
* #212: `BYSETPOS` with values below `-1` was broken and could cause infinite
  loops.
* #211: Fix `BYDAY=-5TH` in recurrence iterator. (@lindquist)
* #216: `ENCODING` parameter is now validated for all document types.
* #217: Initializing vCard `DATE` objects with a PHP DateTime object will now
  work correctly. (@thomascube)


3.4.2 (2015-02-25)
------------------

* #210: iTip: Replying to an event without a master event was broken.


3.4.1 (2015-02-24)
------------------

* A minor change to ensure that unittests work correctly in the sabre/dav
  test-suite.


3.4.0 (2015-02-23)
------------------

* #196: Made parsing recurrence rules a lot faster on big calendars.
* Updated windows timezone mappings to latest unicode version.
* #202: Support for parsing and validating `VAVAILABILITY` components. (@Hywan)
* #195: PHP 5.3 compatibility in 'generatevcards' script. (@rickdenhaan)
* #205: Improving handling of multiple `EXDATE` when processing iTip changes.
  (@armin-hackmann)
* #187: Fixed validator rules for `LAST-MODIFIED` properties.
* #188: Retain floating times when generating instances using
  `Recur\EventIterator`.
* #203: Skip tests for timezones that are not supported on older PHP versions,
  instead of a hard fail.
* #204: Dealing a bit better with vCard date-time values that contained
  milliseconds. (which is normally invalid). (@armin-hackmann)


3.3.5 (2015-01-09)
------------------

* #168: Expanding calendars now removes objects with recurrence rules that
  don't have a valid recurrence instance.
* #177: SCHEDULE-STATUS should not contain a reason phrase, only a status
  code.
* #175: Parser can now read and skip the UTF-8 BOM.
* #179: Added `isFloating` to `DATE-TIME` properties.
* #179: Fixed jCal serialization of floating `DATE-TIME` properties.
* #173: vCard converter failed for `X-ABDATE` properties that had no
  `X-ABLABEL`.
* #180: Added `PROFILE_CALDAV` and `PROFILE_CARDDAV` to enable validation rules
  specific for CalDAV/CardDAV servers.
* #176: A missing `UID` is no longer an error, but a warning for the vCard
  validator, unless `PROFILE_CARDDAV` is specified.


3.3.4 (2014-11-19)
------------------

* #154: Converting `ANNIVERSARY` to `X-ANNIVERSARY` and `X-ABDATE` and
  vice-versa when converting to/from vCard 4.
* #154: It's now possible to easily select all vCard properties belonging to
  a single group with `$vcard->{'ITEM1.'}` syntax. (@armin-hackmann)
* #156: Simpler way to check if a string is UTF-8. (@Hywan)
* Unittest improvements.
* #159: The recurrence iterator, freebusy generator and iCalendar DATE and
  DATE-TIME properties can now all accept a reference timezone when working
  floating times or all-day events.
* #159: Master events will no longer get a `RECURRENCE-ID` when expanding.
* #159: `RECURRENCE-ID` for all-day events will now be correct when expanding.
* #163: Added a `getTimeZone()` method to `VTIMEZONE` components.


3.3.3 (2014-10-09)
------------------

* #142: `CANCEL` and `REPLY` messages now include the `DTSTART` from the
  original event.
* #143: `SCHEDULE-AGENT` on the `ORGANIZER` property is respected.
* #144: `PARTSTAT=NEEDS-ACTION` is now set for new invites, if no `PARTSTAT` is
  set to support the inbox feature of iOS.
* #147: Bugs related to scheduling all-day events.
* #148: Ignore events that have attendees but no organizer.
* #149: Avoiding logging errors during timezone detection. This is a workaround
  for a PHP bug.
* Support for "Line Islands Standard Time" windows timezone.
* #154: Correctly work around vCard parameters that have a value but no name.


3.3.2 (2014-09-19)
------------------

* Changed: iTip broker now sets RSVP status to false when replies are received.
* #118: iTip Message now has a `getScheduleStatus()` method.
* #119: Support for detecting 'significant changes'.
* #120: Support for `SCHEDULE-FORCE-SEND`.
* #121: iCal demands parameters containing the + sign to be quoted.
* #122: Don't generate REPLY messages for events that have been cancelled.
* #123: Added `SUMMARY` to iTip messages.
* #130: Incorrect validation rules for `RELATED` (should be `RELATED-TO`).
* #128: `ATTACH` in iCalendar is `URI` by default, not `BINARY`.
* #131: RRULE that doesn't provide a single valid instance now throws an
  exception.
* #136: Validator rejects *all* control characters. We were missing a few.
* #133: Splitter objects will throw exceptions when receiving incompatible
  objects.
* #127: Attendees who delete recurring event instances events they had already
  declined earlier will no longer generate another reply.
* #125: Send CANCEL messages when ORGANIZER property gets deleted.


3.3.1 (2014-08-18)
------------------

* Changed: It's now possible to pass DateTime objects when using the magic
  setters on properties. (`$event->DTSTART = new DateTime('now')`).
* #111: iTip Broker does not process attendee adding events to EXDATE.
* #112: EventIterator now sets TZID on RECURRENCE-ID.
* #113: Timezone support during creation of iTip REPLY messages.
* #114: VTIMEZONE is retained when generating new REQUEST objects.
* #114: Support for 'MAILTO:' style email addresses (in uppercase) in the iTip
  broker. This improves evolution support.
* #115: Using REQUEST-STATUS from REPLY messages and now propagating that into
  SCHEDULE-STATUS.


3.3.0 (2014-08-07)
------------------

* We now use PSR-4 for the directory structure. This means that everything
  that was used to be in the `lib/Sabre/VObject` directory is now moved to
  `lib/`. If you use composer to load this library, you shouldn't have to do
  anything about that though.
* VEVENT now get populated with a DTSTAMP and UID property by default.
* BC Break: Removed the 'includes.php' file. Use composer instead.
* #103: Added support for processing [iTip][iTip] messages. This allows a user
  to parse incoming iTip messages and apply the result on existing calendars,
  or automatically generate invites/replies/cancellations based on changes that
  a user made on objects.
* #75, #58, #18: Fixes related to overriding the first event in recurrences.
* Added: VCalendar::getBaseComponent to find the 'master' component in a
  calendar.
* #51: Support for iterating RDATE properties.
* Fixed: Issue #101: RecurrenceIterator::nextMonthly() shows events that are
  excluded events with wrong time


3.2.4 (2014-07-14)
------------------

* Added: Issue #98. The VCardConverter now takes `X-APPLE-OMIT-YEAR` into
  consideration when converting between vCard 3 and 4.
* Fixed: Issue #96. Some support for Yahoo's broken vcards.
* Fixed: PHP 5.3 support was broken in the cli tool.


3.2.3 (2014-06-12)
------------------

* Validator now checks if DUE and DTSTART are of the same type in VTODO, and
  ensures that DUE is always after DTSTART.
* Removed documentation from source repository, to http://sabre.io/vobject/
* Expanded the vobject cli tool validation output to make it easier to find
  issues.
* Fixed: vobject repair. It was not working for iCalendar objects.


3.2.2 (2014-05-07)
------------------

* Minor tweak in unittests to make it run on PHP 5.5.12. Json-prettifying
  slightly changed which caused the test to fail.


3.2.1 (2014-05-03)
------------------

* Minor tweak to make the unittests run with the latest hhvm on travis.
* Updated timezone definitions.
* Updated copyright links to point to http://sabre.io/


3.2.0 (2014-04-02)
------------------

* Now hhvm compatible!
* The validator can now detect a _lot_ more problems. Many rules for both
  iCalendar and vCard were added.
* Added: bin/generate_vcards, a utility to generate random vcards for testing
  purposes. Patches are welcome to add more data.
* Updated: Windows timezone mapping to latest version from unicode.org
* Changed: The timezone maps are now loaded in from external files, in
  lib/Sabre/VObject/timezonedata.
* Added: Fixing badly encoded URL's from Google contacts vcards.
* Fixed: Issue #68. Couldn't decode properties ending in a colon.
* Fixed: Issue #72. RecurrenceIterator should respect timezone in the UNTIL
  clause.
* Fixed: Issue #67. BYMONTH limit on DAILY recurrences.
* Fixed: Issue #26. Return a more descriptive error when coming across broken
  BYDAY rules.
* Fixed: Issue #28. Incorrect timezone detection for some timezones.
* Fixed: Issue #70. Casting a parameter with a null value to string would fail.
* Added: Support for rfc6715 and rfc6474.
* Added: Support for DateTime objects in the VCard DATE-AND-OR-TIME property.
* Added: UUIDUtil, for easily creating unique identifiers.
* Fixed: Issue #83. Creating new VALUE=DATE objects using php's DateTime.
* Fixed: Issue #86. Don't go into an infinite loop when php errors are
  disabled and an invalid file is read.


3.1.4 (2014-03-30)
------------------

* Fixed: Issue #87: Several compatibility fixes related to timezone handling
  changes in PHP 5.5.10.


3.1.3 (2013-10-02)
------------------

* Fixed: Support from properties from draft-daboo-valarm-extensions-04. Issue
  #56.
* Fixed: Issue #54. Parsing a stream of multiple vcards separated by more than
  one newline. Thanks @Vedmak for the patch.
* Fixed: Serializing vcard 2.1 parameters with no name caused a literal '1' to
  be inserted.
* Added: VCardConverter removed properties that are no longer supported in vCard
  4.0.
* Added: vCards with a minimum number of values (such as N), but don't have that
  many, are now automatically padded with empty components.
* Added: The vCard validator now also checks for a minimum number of components,
  and has the ability to repair these.
* Added: Some support for vCard 2.1 in the VCard converter, to upgrade to vCard
  3.0 or 4.0.
* Fixed: Issue 60 Use Document::$componentMap when instantiating the top-level
  VCalendar and VCard components.
* Fixed: Issue 62: Parsing iCalendar parameters with no value.
* Added: --forgiving option to vobject utility.
* Fixed: Compound properties such as ADR were not correctly split up in vCard
  2.1 quoted printable-encoded properties.
* Fixed: Issue 64: Encoding of binary properties of converted vCards. Thanks
  @DominikTo for the patch.


3.1.2 (2013-08-13)
------------------

* Fixed: Setting correct property group on VCard conversion


3.1.1 (2013-08-02)
------------------

* Fixed: Issue #53. A regression in RecurrenceIterator.


3.1.0 (2013-07-27)
------------------

* Added: bad-ass new cli debugging utility (in bin/vobject).
* Added: jCal and jCard parser.
* Fixed: URI properties should not escape ; and ,.
* Fixed: VCard 4 documents now correctly use URI as a default value-type for
  PHOTO and others. BINARY no longer exists in vCard 4.
* Added: Utility to convert between 2.1, 3.0 and 4.0 vCards.
* Added: You can now add() multiple parameters to a property in one call.
* Added: Parameter::has() for easily checking if a parameter value exists.
* Added: VCard::preferred() to find a preferred email, phone number, etc. for a
  contact.
* Changed: All $duration properties are now public.
* Added: A few validators for iCalendar documents.
* Fixed: Issue #50. RecurrenceIterator gives incorrect result when exception
  events are out of order in the iCalendar file.
* Fixed: Issue #48. Overridden events in the recurrence iterator that were past
  the UNTIL date were ignored.
* Added: getDuration for DURATION values such as TRIGGER. Thanks to
  @SimonSimCity.
* Fixed: Issue #52. vCard 2.1 parameters with no name may lose values if there's
  more than 1. Thanks to @Vedmak.


3.0.0 (2013-06-21)
------------------

* Fixed: includes.php file was still broken. Our tool to generate it had some
  bugs.


3.0.0-beta4 (2013-06-21)
------------------------

* Fixed: includes.php was no longer up to date.


3.0.0-beta3 (2013-06-17)
------------------------

* Added: OPTION_FORGIVING now also allows slashes in property names.
* Fixed: DateTimeParser no longer fails on dates with years < 1000 & > 4999
* Fixed: Issue 36: Workaround for the recurrenceiterator and caldav events with
  a missing base event.
* Fixed: jCard encoding of TIME properties.
* Fixed: jCal encoding of REQUEST-STATUS, GEO and PERIOD values.


3.0.0-beta2 (2013-06-10)
------------------------

* Fixed: Corrected includes.php file.
* Fixed: vCard date-time parser supported extended-format dates as well.
* Changed: Properties have been moved to an ICalendar or VCard directory.
* Fixed: Couldn't parse vCard 3 extended format dates and times.
* Fixed: Couldn't export jCard DATE values correctly.
* Fixed: Recursive loop in ICalendar\DateTime property.


3.0.0-beta1 (2013-06-07)
------------------------

* Added: jsonSerialize() for creating jCal and jCard documents.
* Added: helper method to parse vCard dates and times.
* Added: Specialized classes for FLOAT, LANGUAGE-TAG, TIME, TIMESTAMP,
  DATE-AND-OR-TIME, CAL-ADDRESS, UNKNOWN and UTC-OFFSET properties.
* Removed: CommaSeparatedText property. Now included into Text.
* Fixed: Multiple parameters with the same name are now correctly encoded.
* Fixed: Parameter values containing a comma are now enclosed in double-quotes.
* Fixed: Iterating parameter values should now fully work as expected.
* Fixed: Support for vCard 2.1 nameless parameters.
* Changed: $valueMap, $componentMap and $propertyMap now all use fully-qualified
  class names, so they are actually overridable.
* Fixed: Updating DATE-TIME to DATE values now behaves like expected.


3.0.0-alpha4 (2013-05-31)
-------------------------

* Added: It's now possible to send parser options to the splitter classes.
* Added: A few tweaks to improve component and property creation.


3.0.0-alpha3 (2013-05-13)
-------------------------

* Changed: propertyMap, valueMap and componentMap are now static properties.
* Changed: Component::remove() will throw an exception when trying to a node
  that's not a child of said component.
* Added: Splitter objects are now faster, line numbers are accurately reported
  and use less memory.
* Added: MimeDir parser can now continue parsing with the same stream buffer.
* Fixed: vobjectvalidate.php is operational again.
* Fixed: \r is properly stripped in text values.
* Fixed: QUOTED-PRINTABLE is now correctly encoded as well as encoded, for
  vCards 2.1.
* Fixed: Parser assumes vCard 2.1, if no version was supplied.


3.0.0-alpha2 (2013-05-22)
-------------------------

* Fixed: vCard URL properties were referencing a non-existent class.


3.0.0-alpha1 (2013-05-21)
-------------------------

* Fixed: Now correctly dealing with escaping of properties. This solves the
  problem with double-backslashes where they don't belong.
* Added: Easy support for properties with more than one value, using setParts
  and getParts.
* Added: Support for broken 2.1 vCards produced by microsoft.
* Added: Automatically decoding quoted-printable values.
* Added: Automatically decoding base64 values.
* Added: Decoding RFC6868 parameter values (uses ^ as an escape character).
* Added: Fancy new MimeDir parser that can also parse streams.
* Added: Automatically mapping many, many properties to a property-class with
  specialized API's.
* Added: remove() method for easily removing properties and sub-components
  components.
* Changed: Components, Properties and Parameters can no longer be created with
  Component::create, Property::create and Parameter::create. They must instead
  be created through the root component. (A VCalendar or VCard object).
* Changed: API for DateTime properties has slightly changed.
* Changed: the ->value property is now protected everywhere. Use getParts() and
  getValue() instead.
* BC Break: No support for mac newlines (\r). Never came across these anyway.
* Added: add() method to the Property class.
* Added: It's now possible to easy set multi-value properties as arrays.
* Added: When setting date-time properties you can just pass PHP's DateTime
  object.
* Added: New components automatically get a bunch of default properties, such as
  VERSION and CALSCALE.
* Added: You can add new sub-components much quicker with the magic setters, and
  add() method.


2.1.7 (2015-01-21)
------------------

* Fixed: Issue #94, a workaround for bad escaping of ; and , in compound
  properties. It's not a full solution, but it's an improvement for those
  stuck in the 2.1 versions.


2.1.6 (2014-12-10)
------------------

* Fixed: Minor change to make sure that unittests succeed on every PHP version.


2.1.5 (2014-06-03)
------------------

* Fixed: #94: Better parameter escaping.
* Changed: Documentation cleanups.


2.1.4 (2014-03-30)
------------------

* Fixed: Issue #87: Several compatibility fixes related to timezone handling
  changes in PHP 5.5.10.


2.1.3 (2013-10-02)
------------------

* Fixed: Issue #55. \r must be stripped from property values.
* Fixed: Issue #65. Putting quotes around parameter values that contain a colon.


2.1.2 (2013-08-02)
------------------

* Fixed: Issue #53. A regression in RecurrenceIterator.


2.1.1 (2013-07-27)
------------------

* Fixed: Issue #50. RecurrenceIterator gives incorrect result when exception
  events are out of order in the iCalendar file.
* Fixed: Issue #48. Overridden events in the recurrence iterator that were past
  the UNTIL date were ignored.


2.1.0 (2013-06-17)
------------------

* This version is fully backwards compatible with 2.0.\*. However, it contains a
  few new API's that mimic the VObject 3 API. This allows it to be used a
  'bridge' version. Specifically, this new version exists so SabreDAV 1.7 and
  1.8 can run with both the 2 and 3 versions of this library.
* Added: Property\DateTime::hasTime().
* Added: Property\MultiDateTime::hasTime().
* Added: Property::getValue().
* Added: Document class.
* Added: Document::createComponent and Document::createProperty.
* Added: Parameter::getValue().


2.0.7 (2013-03-05)
------------------

* Fixed: Microsoft re-uses their magic numbers for different timezones,
  (specifically id 2 for both Sarajevo and Lisbon). A workaround was added to
  deal with this.


2.0.6 (2013-02-17)
------------------

* Fixed: The reader now properly parses parameters without a value.


2.0.5 (2012-11-05)
------------------

* Fixed: The FreeBusyGenerator is now properly using the factory methods for
  creation of components and properties.


2.0.4 (2012-11-02)
------------------

* Added: Known Lotus Notes / Domino timezone id's.


2.0.3 (2012-10-29)
------------------

* Added: Support for 'GMT+????' format in TZID's.
* Added: Support for formats like SystemV/EST5EDT in TZID's.
* Fixed: RecurrenceIterator now repairs recurrence rules where UNTIL < DTSTART.
* Added: Support for BYHOUR in FREQ=DAILY (@hollodk).
* Added: Support for BYHOUR and BYDAY in FREQ=WEEKLY.


2.0.2 (2012-10-06)
------------------

* Added: includes.php file, to load the entire library in one go.
* Fixed: A problem with determining alarm triggers for TODO's.


2.0.1 (2012-09-22)
------------------

* Removed: Element class. It wasn't used.
* Added: Basic validation and repair methods for broken input data.
* Fixed: RecurrenceIterator could infinitely loop when an INTERVAL of 0 was
  specified.
* Added: A cli script that can validate and automatically repair vcards and
  iCalendar objects.
* Added: A new 'Compound' property, that can automatically split up parts for
  properties such as N, ADR, ORG and CATEGORIES.
* Added: Splitter classes, that can split up large objects (such as exports)
  into individual objects (thanks @DominikTo and @armin-hackmann).
* Added: VFREEBUSY component, which allows easily checking whether timeslots are
  available.
* Added: The Reader class now has a 'FORGIVING' option, which allows it to parse
  properties with incorrect characters in the name (at this time, it just allows
  underscores).
* Added: Also added the 'IGNORE_INVALID_LINES' option, to completely disregard
  any invalid lines.
* Fixed: A bug in Windows timezone-id mappings for times created in Greenlands
  timezone (sorry Greenlanders! I do care!).
* Fixed: DTEND was not generated correctly for VFREEBUSY reports.
* Fixed: Parser is at least 25% faster with real-world data.


2.0.0 (2012-08-08)
------------------

* VObject is now a separate project from SabreDAV. See the SabreDAV changelog
  for version information before 2.0.
* New: VObject library now uses PHP 5.3 namespaces.
* New: It's possible to specify lists of parameters when constructing
  properties.
* New: made it easier to construct the FreeBusyGenerator.

[iTip]: http://tools.ietf.org/html/rfc5546

## [Unreleased]

### Upgrade instructions
* `ITip\Broker::processMessage()` now throws `ITipException` for a REQUEST or CANCEL not sent by the organizer of the stored event, and for a REPLY from someone who is not an attendee. Callers (for instance sabre/dav schedulers) must handle it.
* `ITip\Broker::processMessage()` also throws `ITipException` for a REQUEST, CANCEL or REPLY older than the one already applied (RFC 5546 2.1.5). The date, SEQUENCE and instance of the last REPLY applied are kept on the stored ATTENDEE in an `X-LAST-REPLY` parameter, which is not sent to the attendees.
* Malformed input is now reported with the documented exceptions (`InvalidDataException`, `ParseException`) instead of PHP errors. A CalDAV or CardDAV server should answer a 4xx for them, not a 500.
* Stricter validation: `validate()` now reports invalid RRULEs, DURATION and TRIGGER values, `VALUE` types that do not fit a property, nonexistent dates (`20260231`), hour 24, control characters, an empty UID and similar values. Objects already stored with such values may be refused when they are read again.
* Components nested more than 16 levels below the root are now refused by the iCalendar, vCard, jCal and xCal parsers (#258). Objects already stored with deeper nesting may be refused when they are read again.

### Added
* Broker handles an iTIP message that contains only an updated occurrence (#365), and a CANCEL of a single recurrence instance
* Broker sends iTIP messages for modified instances only, and exposes a flag for a change that is not very significant
* Alarms are set correctly for attendees; a REPLY now carries the time zone of the answered occurrence
* FREQ=MINUTELY and FREQ=SECONDLY recurrences now advance by INTERVAL (#31)
* `Component::add()` gives a node added to another document that document as its root
* `ITip\Message::$authorizedFormerOrganizers` lets the caller authorize a REQUEST to take an event over from its stored organizer (RFC 5546 2.1.5); the message itself never can

### Changed
* A DURATION with an explicit `+` sign is read by `DateTimeParser::parse()`
* A date with an omitted year is written `--MMDD` when converting to vCard 4.0
* A PHOTO, LOGO or SOUND keeps its media type through vCard 3 conversion; a base64 `data:` URI with parameters stays a URI
* A native ANNIVERSARY or KIND wins over the Apple/X- extensions whatever the order; extensions of another type become a date or a text
* An EXDATE made for a removed attendee keeps its type (VALUE=DATE) and its instant
* Reordering RRULE lists, or writing numbers with leading zeros (`COUNT=05`, `BYMONTHDAY=5,05`), is no longer a significant change
* A CANCEL never carries a lower SEQUENCE than the stored one, and an absent SEQUENCE is read as 0
* `FloatValue` is written with the fewest plain digits, with no exponent; an infinite value is written `1e999`
* Parsing is faster: TZID lookups, DATE-TIME parsing in time zones with repeated hours, and the reading of properties and parameter values are cheaper
* DATE-TIME validation, jCal export, `expand()` and the conversion of vCards with many anniversaries or KIND lines are faster
* Documents with many custom VTIMEZONEs or many duplicated TZIDs are expanded much faster (#241); the VTIMEZONE lookup is refreshed when a VTIMEZONE or its TZID changes
* Parsing a calendar given as a string, reading lines without parameters, unescaping values, resolving known TZIDs and `expand()` of long series are faster again
* Reading and writing lines with many or long parameters is faster, and iTIP processing is faster and lighter for events with many attendees, many exceptions in a REQUEST, or long series in a REPLY

### Fixed
* YEARLY RRULE with BYMONTH when DTSTART is in another month starts at the first valid date
* iTIP: no REPLY for deleted events without organizer; EMAIL alarms without ATTENDEE and a master without ORGANIZER are tolerated
* iTIP: malformed incoming messages no longer raise PHP errors; an invalid PARTSTAT or REQUEST-STATUS from a REPLY is not stored (#128)
* iTIP: an attendee deleting an event declines the instances they have (#126), and a removed override falls back to the status of the master
* iTIP: a REPLY copies the RECURRENCE-ID of the answered override; a CANCEL of one occurrence keeps every EXDATE line
* iTIP: a CANCEL of an override without master marks it STATUS:CANCELLED instead of leaving no VEVENT (#121); a REPLY to a series with no instances no longer fails (#190)
* iTIP: an EXDATE in another time zone declines the right instance; an empty PARTSTAT reads as NEEDS-ACTION; `DTSTART` of a wrong type is rejected
* iTIP: a DATE EXDATE on a DATE-TIME series no longer sends a DECLINED REPLY for an instance that does not exist
* iTIP: a DATE-TIME EXDATE on an all-day series declines the matching DATE instance, and no instance that does not exist
* iTIP: an organizer deleting an event whose SEQUENCE is at the integer maximum no longer fails with a `TypeError` (a 500 and no CANCEL sent)
* iTIP: a REPLY that lists the other attendees of the event is accepted; only the ATTENDEE that is its sender is read, wherever it is in the list
* Recurrence: no extra monthly occurrence at an UNTIL on a skipped day; instances at a repeated local time use their first occurrence (RFC 5545 3.3.5)
* Recurrence: instance ends keep their exact duration across DST changes; an end before the start is taken as the start; overrides use their own DURATION and drop their recurrence properties
* Recurrence: RDATE instances are yielded in chronological order, resolved in their own time zone, accept PERIOD values, and are all-day for an all-day event (#144)
* Recurrence: an RDATE PERIOD gives its instance the end of the period, so `expand()`, time-range queries and free-busy use the whole period; a period ending past year 9999 ends in 9999 (#253)
* Recurrence: an all-day event with an HOURLY, MINUTELY or SECONDLY RRULE yields each of its days once, instead of one instance per instant with the same RECURRENCE-ID and free-busy extending a day too far
* Recurrence: an override-only object yields every override, and a master without RRULE is expanded with its overrides
* Recurrence: `expand()` keeps the instances of every master sharing a UID, returns no end before the start (#135), and selects non-recurring events in the reference time zone
* Recurrence: `EventIterator` by UID only reads the VEVENTs with that UID, so a VFREEBUSY or VTODO sharing the UID of a recurring event no longer makes free-busy queries fail with a `TypeError`; a UID with no event is refused
* Recurrence: BYDAY, BYWEEKNO (negative values, WKST), BYYEARDAY, BYSETPOS and BYMONTH rules in YEARLY, MONTHLY, WEEKLY and DAILY frequencies give the dates the RFC prescribes (#62, #129, #130)
* Recurrence: invalid RRULEs (no FREQ, lists in single-valued parts, huge INTERVAL, UNTIL as a duration, non-numeric BY* values) throw `InvalidDataException` or end instead of hanging or raising PHP errors
* Recurrence: COUNT with UNTIL stops at the first of them; no instance after year 9999, and an instance ending past 9999 is clamped (so `expand()` does not fail)
* Recurrence: BYHOUR keeps the minutes of DTSTART across a 30-minute DST change (Australia/Lord_Howe)
* Dates and time zones: nonexistent dates, hour 24, empty or overflowing values and a DATE-TIME holding a duration throw `InvalidDataException`; a TZID on a DATE value no longer changes the reference zone
* Time zones: `GMT+hhmm` and `+hh:mm` TZIDs resolve correctly; an unknown TZID follows the rules of its VTIMEZONE; offsets with seconds are supported; a non-numeric X-MICROSOFT-CDO-TZID is not read as a CDO id (#155)
* Time zones: a custom VTIMEZONE whose observances start in years 0024-0069 is no longer read as 2024-2069; a known TZID name (Windows, Exchange, Lotus, IANA) follows a VTIMEZONE that contradicts its zone
* Time zones: a VTIMEZONE with an `RDATE;VALUE=RECUR` no longer raises "Array to string conversion" (#259)
* A cloned document is the root of its own nodes
* A property named like a component (`VFREEBUSY:x`, `VEVENT:x`) is no longer taken for one: free-busy keeps the busy time of the real components, and the Broker is not confused by it
* Free-busy: overrides, RDATE-only events and recurring AVAILABLE are counted; STATUS and TRANSP are read per instance (#125); malformed VFREEBUSY, empty or inverted intervals and AVAILABLE without DTSTART, DTEND or DURATION are ignored (#77)
* Free-busy: a VAVAILABILITY or AVAILABLE line of the wrong kind no longer makes every free-busy query of its owner fail
* Free-busy: an event that cannot be read (DTSTART or DTEND of type PERIOD or TEXT, missing DTSTART, a value that does not parse) is ignored instead of making the free-busy request of the whole calendar fail with a 500
* VALARM: `isInTimeRange()` is bounded by the range, not by REPEAT; an alarm with no anchor throws `InvalidDataException`; `validate()` refuses a relative TRIGGER with nothing to relate to
* VALARM: a TRIGGER related to an end that is before the start is taken at the start, so reminders of such events are found in the same calendar-query windows as their instances
* VALARM: a `RELATED=END` trigger of an all-day event without end is anchored a day after its start, so calendar-query time ranges no longer match it a day early
* VEVENT, VTODO and VJOURNAL `isInTimeRange()` ignore DTSTART, DUE or DTEND values that are not dates
* Parser: quoted-printable is decoded once, a bare CR is dropped from TEXT and parameter values, a line `0` is no longer lost, and a vCard is read the same way wherever VERSION is (#140, #147, #154, #156)
* Parser: properties named BEGIN or END, nested VCALENDAR/VCARD and a multi-valued VALUE parameter are rejected; nameless parameters are resolved before the property is created
* Text: N and ADR components are read back as lists; the groups `0` and empty are kept; `"\,"` is unescaped in URL values (#69); an empty name is rejected
* Time: a TIME with a dash after the hour (`10-`) or a lone `-` is now invalid
* A UTC-OFFSET with a trailing line feed is now invalid, so the jCal served agrees with the stored iCalendar
* jCal/jCard: malformed shapes, invalid names, line breaks, empty lists, a lone null, booleans for non-BOOLEAN values, non-finite numbers and values a property cannot hold are refused with a `ParseException` (#34, #91, #136, #151, #192)
* jCal/jCard: a BOOLEAN given as a string keeps its meaning (#185); an UNKNOWN value round-trips; a parameter named GROUP, an empty group and sub-components of a vCard no longer break the export (#137)
* jCal/jCard: a null group is refused; a null inside a value list is read as an empty value, so the round trip is stable; a date-and-or-time property with several values is refused; a URI property with a structured name (such as GENDER) is exported as one value that can be read back
* jCal/jCard: a number in a text value keeps all its digits instead of being rounded to 14, and a number or boolean parameter value is stored as its JSON text (#260)
* jCal: a UTC `Z` is decided per value, an unresolved TZID is exported without `Z`, an RRULE UNTIL that is a DATE stays a DATE, and VALUE is not added for the default type
* Validation: repaired property names are checked before the property is validated (#139); duplicated required properties are not repaired by a copy; an empty UID, invalid DUE, DURATION, TRIGGER, RRULE, UTC-OFFSET, PERIOD, FLOAT, TIMESTAMP and non-UTF-8 parameter values, and every control character are reported (#153)
* Validation: an RRULE removed for lacking FREQ no longer makes a PUT fail for its other problems (#193)
* Validation: a property name repaired into a non-text property no longer keeps a line break in its value
* vCard conversion: a missing VERSION is repaired first, duplicated VERSION lines are checked (#145), `getValue()` of a single list is a string (#146), and a BINARY value that is not base64 is no longer erased
* vCard 3.0 / 4.0 conversion: malformed `data:` URIs, unknown VALUE on PHOTO/LOGO/SOUND, ITEMn groups, `1604` omit-year dates, `\n` in X-ADDRESSBOOKSERVER-MEMBER and repeated anniversary or kind extensions are handled without loss (#148, #157, #186, #187, #195, #196, #197)
* vCard 3.0 conversion: a `data:` URI without a media type stays a URI instead of becoming a BINARY that loses its `text/plain` type on the way back (#205)
* vCard 3.0 conversion: a property preferred twice (`PREF=1;TYPE=PREF`) stays preferred once through a round trip; a native ANNIVERSARY is no longer replaced by its X-ANNIVERSARY twin; a yearless date with its own X-APPLE-OMIT-YEAR gets it once
* vCard 4.0 conversion: a native ANNIVERSARY of another type (for instance a URI) becomes a date or a text (#206)
* vCard 4.0 conversion: a text anniversary loses X-APPLE-OMIT-YEAR; the labelled anniversary is compared without its omitted year; a vCard 3 `--MM-DD` date is written `--MMDD`
* vCard conversion: KIND is always text whatever its VALUE (RFC 6350), and an unknown VALUE is dropped when X-ADDRESSBOOKSERVER-KIND, X-ABSHOWAS or MEMBER extensions are mapped, so a card is stable across 4 -> 3 -> 4
* vCard dates and times: extended-format `HH:MM`, TIMESTAMP, and values with a missing field are read and written correctly (#131, #132, #194)
* A vCard 2.1 with N or ADR lists serializes without "Array to string" (#141)

### Security
* A REQUEST or CANCEL is refused unless its sender organizes the stored event; it is also refused onto a stored object that is not only events
* A REQUEST or CANCEL no longer replaces a later one: an earlier message delivered late or sent again is refused, so it can no longer bring back a former date or place, or a meeting cancelled since (RFC 5546 2.1.5). A message dated more than a day in the future counts as sent when it is received, so a forged invitation can no longer block the later updates and cancellations of an organizer
* A REPLY from someone who is not an attendee no longer adds them to the event
* A REPLY only answers for its sender: only the ATTENDEE that is the sender is read, and a REPLY without it is refused, so an attendee can no longer answer for another one
* A REPLY no longer replaces a later one: an earlier REPLY delivered late or sent again is refused and no longer restores a former PARTSTAT
* A REPLY is checked against the event it actually updates: with duplicated events of the same date, duplicated overrides or several masters, the attendee of another copy can no longer be added to the updated event as a party crasher when `acceptPartyCrashers` is false
* A REPLY to a new instance of a series with several masters copies the master it was checked against, so the attendee of another master is no longer added to it as a party crasher
* A REPLY carrying thousands of RECURRENCE-IDs no longer holds a worker for minutes: the series is expanded once for all of them
* jCal/jCard names and values can no longer inject properties or break the stored object with CR/LF or other separators
* Parsing and serializing no longer exhaust memory or CPU on crafted input: parameter tokens are read one at a time, parameter value lists serialize in linear time, and RRULE scans stop after a 400-year cycle
* Deeply nested components (hundreds of levels) can no longer exhaust the call stack while parsing, be cloned into attendees' calendars by the iTIP broker, or make every jCal REPORT of a calendar fail (#258)
* A VALARM with a huge REPEAT and an RRULE with a huge INTERVAL or a SECONDLY AVAILABLE no longer stall time-range and free-busy requests
* A DAILY or WEEKLY RRULE with BYHOUR that rarely matches (such as `FREQ=DAILY;BYMONTH=2;BYDAY=MO;BYHOUR=0`) no longer takes tens of seconds to expand
* Free-busy queries no longer take minutes on many periods: they are merged in one sorted sweep (#240)
* Objects with very many distinct property names, duplicated properties or components, or lines producing validation messages no longer take quadratic time in `children()`, `validate()` and `serialize()` (GHSA-8v65-xfmf-c3gh, GHSA-jp8w-jw4j-9c9c, GHSA-pprh-h9rw-g24w)
* Repairing an object with very many RRULEs without FREQ no longer takes quadratic time: they are removed in one step
* An RRULE with many repeated BYDAY, BYMONTHDAY, BYYEARDAY, BYWEEKNO, BYHOUR, BYMONTH or BYSETPOS values no longer takes minutes to expand (GHSA-m9jg-px86-5x7m)
* iTIP processing of events with many overrides and EXDATE lines is no longer quadratic
