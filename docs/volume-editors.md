# Guide for volume editors

This guide is for the editors of an edited volume. It explains how to take
the chapters of your volume from the invitation to their accepted versions in
the book.

As volume editor, you take every decision about the chapters. The press
managers and series editors decide on the proposal and on the finished book.
They are not part of the chapter workflow.

The screenshots come from the plugin's demo data (see
[`dev/README.md`](../dev/README.md#lifecycle-fixture)). In the demo, the
volume editor is the account `fxvoled`.

## Contents

1. [Before you start](#before-you-start)
2. [How a chapter moves through the workflow](#how-a-chapter-moves-through-the-workflow)
3. [Your volumes](#your-volumes)
4. [The chapters board](#the-chapters-board)
5. [Inviting the chapter authors](#inviting-the-chapter-authors)
6. [Writing to an author](#writing-to-an-author)
7. [Who sees the correspondence](#who-sees-the-correspondence)
8. [The volume page](#the-volume-page)
9. [While the authors write](#while-the-authors-write)
10. [A chapter arrives](#a-chapter-arrives)
11. [Reviewing a chapter](#reviewing-a-chapter)
12. [Deciding on a chapter](#deciding-on-a-chapter)
13. [Revisions](#revisions)
14. [Bringing the chapters into the book](#bringing-the-chapters-into-the-book)
15. [What the chapter authors see](#what-the-chapter-authors-see)
16. [Emails](#emails)

## Before you start

You become the volume editor of a book when both of these are true:

- You are listed among the book's contributors with the contributor role
  **Editor**.
- The e-mail address of that contributor entry belongs to your user account
  in the press.

If the book has no contributor with the Editor role, the person who submitted
the book counts as volume editor.

The first time you open your chapters board, the plugin adds you to the
press's **Volume Editor** group. Every time a chapter arrives, it assigns you
to that chapter through this group. This assignment is what lets you take
decisions on chapters. It gives you no access to other submissions in the
press.

## How a chapter moves through the workflow

Every chapter has two parts. First the author **contributes** the chapter:
they accept the invitation, write it and upload a first version. Then the
chapter is **reviewed**: with the first upload, the chapter gets its own
submission in OMP. You review and decide on it with OMP's normal tools,
exactly as for a book.

```mermaid
flowchart LR
    A[Invited] --> B[Account created]
    B --> C[Writing]
    C -->|first version uploaded| D[Chapter submission<br/>waiting for you]
    D --> E[Internal and/or<br/>external review]
    E -->|request revisions| F[Author revises]
    F --> E
    E -->|accept| G[Accepted]
    G -->|all chapters settled| H[Copied into the book]
    A -.->|author declines| X[Closed]
    C -.->|author withdraws| X
    E -.->|you decline| X
```

The chapter submissions are hidden from the press-wide lists of the
editorial dashboard, so that they don't mix with the press's books. You
reach them from the chapters board (menu **Edited volumes**) or under
**Assigned to me**.

## Your volumes

In the dashboard's menu, open **Edited volumes**. It lists **Proposals** and,
below it, every volume you edit that is collecting chapters or is complete.
Each volume opens its chapters board.

**Proposals** shows all the volumes you edit, with their phase. Volumes that
are collecting chapters, or that are complete, have a **Chapters board** link.
The page's address is `/{press}/ompCollectionManager/proposals`, for example
`https://press.example.org/index.php/mypress/en/ompCollectionManager/proposals`.

![The proposals page lists the volume editor's volumes](images/volume-editors/01-proposals.png)

The proposal decisions (accept or decline) are taken by the press managers.
Volume editors see the phase of each proposal but no decision buttons.

## The chapters board

The chapters board is your overview of the volume. Each chapter is a card,
in one of five columns:

| Column | The chapter is … | Who acts next |
| --- | --- | --- |
| Invitation | invited, link opened, or the author has created an account | the author |
| Writing | being written, or revisions were requested | the author |
| Review | delivered and waiting for you or the reviewers | you, or the reviewers |
| Accepted | accepted by you | nobody: it waits for the other chapters |
| Closed | declined by the author, withdrawn, or declined by you | nobody |

![The chapters board](images/volume-editors/02-board.png)

Each card shows:

- the chapter number, title and author;
- a status label, for example "Writing", "Internal review, round 1" or
  "Revision submitted";
- the deadline ("due in 6 d") or, in red, how many days the chapter is
  overdue. A red edge marks an overdue card;
- review progress dots: green for a review that is in, yellow for a reviewer
  who has agreed but not finished, grey for one who has not answered yet;
- the title, which opens the chapter page (see
  [Writing to an author](#writing-to-an-author)). Once the chapter has been
  uploaded, the chapter page links on to the chapter's own workflow in OMP.

**Book workflow** opens the book itself.

## Inviting the chapter authors

When the press accepts the proposal, every proposed chapter gets a chapter
author with a personal **one-click link**. The press managers usually send
the invitations right after accepting the proposal. If some chapter authors
have not been invited yet, the board shows a **Send … invitation(s)**
button. It sends one invitation per author, each to that author alone.

![The board offers to send the invitations that are still missing](images/volume-editors/03-board-invite.png)

A card in the Invitation column whose author has no account yet shows the
**One-click link (copy for the author)**. You can send this link yourself,
for example if the invitation ended up in spam. The link stays valid. The
author's first visit creates their account, and later visits ask them to
log in.

An author who does not want to contribute can decline from the link. The
chapter then moves to Closed.

The **Send … invitation(s)** button sends the press template as it is. To
write to each author yourself, use the chapter pages instead.

## Writing to an author

Click a chapter's title on the board to open its chapter page. It works for
every chapter, whether or not anything has been uploaded.

- **Author**: name, email address, and whether the author has an account.
- **Deadline**: the deadline for the first version. Normally it follows the
  volume deadline. Under **Set a different deadline for this chapter** you
  can give this chapter its own date; leave the field empty to follow the
  volume again. Without any deadline, no invitation can be sent: the email
  names it, and reminders are timed from it.
- **One-click link**: the author's personal link, with a copy button. Do not
  open it yourself: that marks the invitation as opened.
- **History**: what happened so far, newest first: invitations and
  reminders sent (and by whom), the link opened, the account created, the
  emails you wrote from this page, and the entries you added to the record.
  "Chapter link created" is when the link was made, not when an email went
  out. Entries with a text open when you click them.

On the right is an email to the author. Which one depends on where this
author stands:

- **Invitation email**, as long as the author hasn't answered: no account
  yet, nothing uploaded, chapter not closed. Opening the link alone doesn't
  count as an answer. The text comes from the press template "Chapter
  invitation", filled in with the author's name, the chapter title, the
  deadline and the link. Click **Send invitation**. Once an invitation has
  gone out, the button reads **Send again**, for example when the first one
  ended up in spam. Tick **then open the next chapter** to work through the
  volume one chapter after the other.
- **Message to the author**, once the author has answered (or the chapter is
  closed). It starts from the press template "Chapter message": a
  salutation, an empty paragraph for your text, and the link to the
  author's chapter page. Click **Send message**.

The link under the box switches to the other kind, **Write a message
instead** or **Send the invitation instead**, for the cases in between, such
as an author who answered by email but never opened the link.

The text box shows the email as the author will see it. Format it as you
like, and paste text from elsewhere. Links appear as short link text ("Open
your chapter page") rather than long addresses. An invitation can't be sent
if you deleted the author's own link from the text. If a chapter has several
authors, choose the recipient under **To**; each gets their own email with
their own link.

Every email sent from this page is kept in the chapter's history with its
subject and text, as you sent it. If the press has switched off plugin
emails, the entry is marked "not sent: emails switched off".

**Add to record.** OMP doesn't see the author's answers, or emails you write
from your own mail program. To keep them with the chapter, click **Add to
record** above the history:

- **Title**: for example "Email by author Feb 2nd" or "My reply March 25th".
- **Date**: when it happened. The history is sorted by this date, so set it
  to the day of the email, not today.
- **Author**: if the chapter has several authors, whom it concerns.
- **Text**: paste the email. Formatting such as bold, lists and links is
  kept; anything else (tables, colours, scripts) is reduced to its text.

Entries in the record can't be changed or deleted afterwards: the record is
meant to show later what happened. To correct an entry, add another one.

**Note for invitations.** If most of your emails need the same paragraph,
for example to explain an earlier message, write it once in **Note for
invitations** on the chapters board. Every invitation you open afterwards
starts with it after the salutation, and you can still adjust it for each
author. Changing the note does not change emails already sent.

## Who sees the correspondence

A book's editors usually share the correspondence with its authors. In the
book's settings, under **Correspondence**, tick the people who should always
read along. The list offers the book's editors: everyone entered as an
Editor among the book's contributors, also those without an OMP account
(they are marked "no account"). Series editors and press managers are not on
it: the list is for the day-to-day work with the chapter authors. Until you
save this section, the list is all of the book's editors.

- **Emails written to one author** (from the chapter page, and OMP's own
  emails such as decisions or discussion messages): everyone on the list
  except you gets a copy in **Cc**. The author sees who is copied.
- **Every email to an author** has everyone on the list, and you, as
  **Reply-To**. When the author answers, all of you get the answer.
- **Emails to all authors at once** (invitations from the board,
  announcements) send no copies. Otherwise each of you would get one copy
  per author. Answers still go to everyone on the list.
- Someone who is no longer an editor of the book drops off the list
  automatically.
- With nobody ticked, nobody gets copies and answers go to the sender.
- "Message the editors" on the volume page writes to everyone on the list.
  "Contact for questions" in the author guidelines is used only if nobody is
  listed.

The emails go out from the press's mail address, so that they don't end up
in spam; your own address is in Reply-To. They end with your signature from
your OMP profile, or your name if you have none.

## The volume page

The volume page collects everything a chapter author needs in one place:
the timeline, the author guidelines, your announcements, the downloads, who
the volume editors are, and how far the volume has come. Authors reach it
through **About this volume** on their chapter page, or through the link in
their invitation. Invited authors can read it before they create an account,
so they can decide whether to accept. The page is not public: only the
volume's chapter authors and its editors can open it.

![The volume page as a chapter author sees it](images/volume-editors/13-volume-page.png)

"Where the volume stands" shows how many chapters are not started yet, being
written or revised, in review, and accepted. It names no chapter and no
author, and it leaves out declined and withdrawn chapters.

Under "About the volume", the abstract and the table of contents are folded:
authors open them when they need them. The table of contents lists each
chapter with its authors, as entered for the chapter in the book. A volume
taken over from an existing book has no concept; the abstract comes from the
book.

Your volume has three tabs: **Chapters** (the board), **Volume page** (the
page as the authors see it) and **Settings**, where you edit what the page
shows:

| Section | What you set |
| --- | --- |
| From the book | Nothing: title, series, editors, abstract and keywords come from the book. **Edit in the book workflow** opens the book. |
| Timeline | The milestones, each with a date (`YYYY-MM-DD`) or a text such as "Autumn 2027". Mark one milestone as the **chapter deadline**. |
| Author guidelines | Length, language, citation style, abstract and keywords, file format, figures, licence, review, house style notes, a contact for questions. A citation style from the list adds a link to its file for Zotero and other reference managers. The **+** next to the list uploads a CSL file (`.csl`) and picks it; the style is then offered to every volume of the press, and uploading a file with the same style id again replaces it. |
| Downloads | Files for the authors, such as the Word template, a style sheet or a `.csl` citation style. |
| Announcement | A message at the top of the page. It can also go to the authors by email. |
| Visibility | Whether the authors see the progress counts and the table of contents, and whether it shows author names (shown unless you turn it off). |

![The timeline in the volume settings](images/volume-editors/14-volume-settings.png)

The milestone you mark as the chapter deadline becomes the deadline of the
volume. When you change it, **Also move the deadline of chapters that follow
the volume deadline** gives the new date to every chapter that has no
deadline of its own and is not delivered yet. A chapter whose deadline you
or the press set to a different date keeps it. Reminders then refer to the
new date. You can also leave every milestone unmarked; the chapter deadlines
then stay as they are.

An author whose chapter has a deadline of its own sees that date on their
volume page instead of the volume deadline, marked "your date", with the
volume deadline next to it. It is also the date in their calendar download.
If no milestone is marked as the chapter deadline, the author's deadline
appears as an extra milestone, "Your chapter deadline".

An announcement sent by email goes only to authors who have already
received their invitation, one message each. Authors of declined or
withdrawn chapters don't get it.

Press managers can open and change these settings too.

## While the authors write

Cards in the Writing column show how many days are left until the deadline,
or how many days the chapter is overdue. Authors upload their chapter from
their own chapter page, so there is nothing for you to do here.

The plugin reminds the authors of their deadline by email:

- 14 days before the deadline;
- if nothing has arrived, the day after the deadline, then every 14 days, at
  most three times.

Reminders go only to authors whose invitation was sent at least a week
earlier. They stop once the first version arrives, or when the author
declines or withdraws. They come from the press, signed by the editors of the
book, and replies go to the
[correspondence list](#who-sees-the-correspondence). When you change a
deadline, the reminders start again for the new date.

The chapter page shows under the deadline when the next reminder goes out.
Use **Pause reminders** there if you have agreed on something else with the
author, and **Resume reminders** to switch them on again. To write to an
overdue author yourself, use the chapter page.

An author can withdraw the chapter while writing it. The chapter then moves
to Closed.

## A chapter arrives

When the author uploads the first version, the plugin creates the chapter
submission:

- the title is the chapter title, and the subtitle reads "Chapter n of
  *book title*";
- the chapter author is its author;
- you, and any other volume editors, are its editors;
- the uploaded file is its manuscript.

The card moves to Review with the label "Awaiting editors". The chapter also
appears on your editorial dashboard under **Assigned to me**.

![Chapter submissions under "Assigned to me"](images/volume-editors/04-dashboard.png)

Open the chapter from its chapter page (**Open chapter workflow**) or from the
dashboard. The chapter submission starts in the **Submission** stage, like any new submission. From here you
can:

- **Send to Internal Review**: review by you and your co-editors, or by
  colleagues of the volume;
- **Send to External Review**: peer review;
- **Accept and Skip Review**;
- **Decline Submission**.

![A new chapter submission in the Submission stage](images/volume-editors/05-submission-stage.png)

## Reviewing a chapter

The chapter's review works like the review of any OMP submission. You can use
internal review, external review, or both, one after the other:

1. In the review decision, select the files the reviewers get.
2. **Add Reviewer** for each reviewer, with a response and a review deadline.
3. Follow the reviews in the round. The board shows the same progress as dots
   on the card.
4. Read the reviews with **Read Review**, and talk with the author or the
   reviewers under **Tasks & Discussions**.

![A chapter in internal review](images/volume-editors/06-internal-review.png)

![A chapter in external review with two reviews](images/volume-editors/07-external-review.png)

## Deciding on a chapter

When the reviews are in, the round status says so, and the card reads
"…: reviews ready" or "…: decision due". The decision buttons are in the
review stage:

| Decision | Effect on the chapter |
| --- | --- |
| Request Revisions | the author is asked for a revised version. Choose whether the revision gets a new review round. The card moves to Writing. |
| Accept Submission | the chapter is accepted and moves on to copyediting in its own workflow. The card moves to Accepted. |
| Create New Review Round | another round with the current version |
| Decline Submission | the chapter is not accepted. The card moves to Closed. |

![Requesting revisions](images/volume-editors/08-request-revisions.png)

In the decision forms, you choose which reviews the author may see and write
the message to the author. The author sees the shared reviews on their
chapter page, anonymised as "Reviewer A", "Reviewer B", and so on.

## Revisions

After you request revisions, the author uploads the revised chapter from
their chapter page. The file lands in **Revisions Uploaded** of the current
review round, and the round status changes to "Revisions have been submitted
and a decision is needed". The card moves back to Review with the label
"Revision submitted".

![A revision has arrived; the decision is due](images/volume-editors/09-revision-submitted.png)

You then decide again: accept, request further revisions, open a new review
round, or decline.

## Bringing the chapters into the book

When every chapter is either accepted or closed, the board shows **Copy
accepted chapters into the book**.

![Every chapter is settled, so the chapters can be copied into the book](images/volume-editors/10-rollup.png)

This step copies the newest version of each accepted chapter into the book as
a *Chapter Manuscript* that is linked to its chapter. It also marks the
volume as complete. The chapter submissions keep their full review history.

![The board after the chapters are in the book](images/volume-editors/12-complete.png)

The book stays where it is in its own workflow. From here, the press
managers and series editors continue with the book, for example with "Accept
and Skip Review" to send it to copyediting.

## What the chapter authors see

Chapter authors don't use the editorial dashboard. Their one-click link
leads to a chapter page with:

- a progress bar: Invited → Writing → Review → Revisions → Accepted;
- what they need to do now, with the deadline;
- the upload for the first version, and later for revisions;
- the reviews you shared with them;
- their files;
- a link to the discussions with you, and buttons to decline or withdraw;
- a link to the [volume page](#the-volume-page).

![The chapter page of an author asked for revisions](images/volume-editors/11-author-page.png)

## Emails

Every email the plugin sends follows three rules:

- Chapter authors get no email from the press before their chapter is part of
  an accepted proposal.
- Every email is sent by an editor, except the deadline reminders. This
  includes announcements you choose to email from the volume settings.
- An email to a chapter author carries in Cc only the book's
  [correspondence list](#who-sees-the-correspondence), and never Bcc.

The plugin enforces the third rule also on the emails you send from the
chapter workflow, for example decision emails or discussion messages, and records
each email in the plugin's email log.
If the press has switched off plugin emails, nothing is sent, and the attempt
is still recorded.

The texts come from email templates the press can edit in OMP's email
settings (Settings > Workflow > Emails): "Chapter invitation" for
invitations, "Chapter message" for messages from the chapter page, and the
"Chapter deadline reminder" and "Chapter overdue reminder" for the
reminders. Changing a template doesn't change emails already sent.

No automatic "submission received" email goes to the author when a chapter
arrives. If you want to confirm receipt, write to the author from a
discussion.
