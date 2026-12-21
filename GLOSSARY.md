# OpenAustralia.org.au

The PHP web application behind OpenAustralia.org.au, where people read Australian parliamentary debates and sign up to
email alerts about what their representatives say.

## Language

### Alert emails

**Suppression**:
A record that mail to an email address has failed permanently, so alert emails to that address are no longer sent. The
person's alerts are kept.
_Avoid_: Block, blacklist, bounce record

**Lift**:
Ending a suppression by hand, after the person has written in to say their mailbox works again. The suppression is kept
with the time it was lifted. Following a confirmation link never lifts one.
_Avoid_: Restore, unsuppress, resume, reactivate

**Paused**:
What the notice tells people when their address is suppressed. It is the plain-language word for people, not another
name for the record itself.
_Avoid_: Suspended, disabled, blocked

### Email domains

**Domain check**:
One lookup of the domain part of an email address (never the part before the `@`) with UserCheck, and what it said
about that domain. Every check is recorded. A disposable or no mailbox verdict also refuses the sign-up, and a failed
check never does.
_Avoid_: Spam score, validation, verification

**Disposable**:
UserCheck says the domain provides temporary addresses that anyone can create and throw away.
_Avoid_: Fake, burner, spam domain

**Relay**:
UserCheck says the domain forwards mail on to another mailbox.
_Avoid_: Alias, forwarder

**No mailbox**:
UserCheck found no mail servers for the domain, so mail to it cannot arrive.
_Avoid_: Invalid, dead, bounce

**Flagged as spam**:
UserCheck's own flag that the domain is linked to spam. It is their finding, not ours.
_Avoid_: Spammer, spam account

**Unchecked**:
A domain that has never had a successful domain check, including one whose lookups failed or were held back by the
budget. A domain checked earlier keeps its last result, even when that result is old enough to be looked up again.
_Avoid_: Unknown, pending
