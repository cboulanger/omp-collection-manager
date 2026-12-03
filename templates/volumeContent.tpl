{**
 * templates/volumeContent.tpl
 *
 * The volume page body, used by the author view (volumeAbout.tpl) and the
 * editors' preview (volumePreview.tpl). Sections without content are left out.
 *}
<div class="ocm-vol">
	{if $series}<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.volumePage.series" series=$series|escape}</p>{/if}
	<h1>{$bookTitle|escape}</h1>
	{if $editors}
		<p class="ocm-sub">{translate key="plugins.generic.ompCollectionManager.volumePage.editedBy"} {foreach from=$editors item=editor name=ed}{$editor.name|escape}{if !$smarty.foreach.ed.last}, {/if}{/foreach}</p>
	{/if}

	{if $ownChapter}
		<div class="ocm-box ocm-mine">
			<div>
				<div class="ocm-note">{translate key="plugins.generic.ompCollectionManager.volumePage.yourChapter"}</div>
				<div class="t">{$ownChapter.number}. {$ownChapter.title|escape}</div>
				<span class="ocm-pill tone-{if $ownChapter.overdue}late{else}{$ownChapter.tone}{/if}">{$ownChapter.statusLabel|escape}</span>
				{if $ownChapter.deadline}
					<span class="ocm-note">{translate key="plugins.generic.ompCollectionManager.chapter.deadline"}: <strong>{$ownChapter.deadline|escape}</strong>
					{if $ownChapter.daysLeft !== null}· {if $ownChapter.daysLeft < 0}{translate key="plugins.generic.ompCollectionManager.board.overdue" days=$ownChapter.daysOverdue}{else}{translate key="plugins.generic.ompCollectionManager.volumePage.daysLeft" days=$ownChapter.daysLeft}{/if}{/if}</span>
				{/if}
			</div>
			{if $ownChapter.url}<a class="ocm-btn pri" href="{$ownChapter.url|escape}">{translate key="plugins.generic.ompCollectionManager.volumePage.openChapter"}</a>{/if}
		</div>
	{/if}

	{if $announcement}
		<div class="ocm-annc">
			<strong>{translate key="plugins.generic.ompCollectionManager.volumePage.fromEditors"}</strong>
			<span class="ocm-note">{$announcement.date|escape}{if $announcement.by} · {$announcement.by|escape}{/if}</span>
			<div class="b">{$announcement.body|escape}</div>
			{if $olderAnnouncements}
				<details>
					<summary>{translate key="plugins.generic.ompCollectionManager.volumePage.olderAnnouncements" number=$olderAnnouncements|@count}</summary>
					{foreach from=$olderAnnouncements item=older}
						<p><span class="ocm-note">{$older.date|escape}{if $older.by} · {$older.by|escape}{/if}</span><br><span class="ocm-pre">{$older.body|escape}</span></p>
					{/foreach}
				</details>
			{/if}
		</div>
	{/if}

	<div class="ocm-vol-grid">
		<div>
			{if $progress && $progress.total}
				<h2>{translate key="plugins.generic.ompCollectionManager.volumePage.progress"}</h2>
				<div class="ocm-box">
					<div class="ocm-note">{translate key="plugins.generic.ompCollectionManager.volumePage.progress.total" number=$progress.total}</div>
					<div class="ocm-bar" role="img" aria-label="{translate key="plugins.generic.ompCollectionManager.volumePage.progress"}">
						{foreach from=["notStarted","writing","review","accepted"] item=stage}
							{if $progress.$stage}<span class="c-{$stage}" style="flex:{$progress.$stage}"></span>{/if}
						{/foreach}
					</div>
					<div class="ocm-legend">
						{foreach from=["notStarted","writing","review","accepted"] item=stage}
							<span><i class="c-{$stage}"></i>{translate key="plugins.generic.ompCollectionManager.volumePage.progress.$stage" number=$progress.$stage}</span>
						{/foreach}
					</div>
				</div>
			{/if}

			{if $timeline}
				<h2>{translate key="plugins.generic.ompCollectionManager.volumePage.timeline"}</h2>
				<ul class="ocm-tl">
					{foreach from=$timeline item=milestone}
						<li class="{$milestone.state}"><span class="d">{$milestone.display|escape}</span> <span class="l">{$milestone.label|escape}{if $milestone.isOwnDeadline} <span class="ocm-pill tone-writing">{translate key="plugins.generic.ompCollectionManager.volumePage.yourDate"}</span>{if $milestone.volumeDate} <span class="ocm-note">{translate key="plugins.generic.ompCollectionManager.volumePage.volumeDate" date=$milestone.volumeDate|escape}</span>{/if}{/if}</span>{if $milestone.state == 'now'}<span class="you">← {translate key="plugins.generic.ompCollectionManager.volumePage.youAreHere"}</span>{/if}</li>
					{/foreach}
				</ul>
			{/if}

			{if $guidelines || $citationNotes || $houseStyle}
				<h2>{translate key="plugins.generic.ompCollectionManager.volumePage.guidelines"}</h2>
				{if $guidelines}
					<dl class="ocm-facts">
						{foreach from=$guidelines item=item}
							<dt>{$item.label|escape}</dt>
							<dd>{$item.value|escape}{if $item.key == 'guidelines.citationStyle'}{if $citationNotes}<br><span class="ocm-note ocm-pre">{$citationNotes|escape}</span>{/if}{if $citation.csl}<br><a class="ocm-note" href="{$citation.csl|escape}">{translate key="plugins.generic.ompCollectionManager.volumePage.cslLink"}</a>{/if}{/if}</dd>
						{/foreach}
					</dl>
				{/if}
				{if $citationNotes && !$citation}
					<div class="ocm-box" style="margin-top:14px"><h3>{translate key="plugins.generic.ompCollectionManager.volumePage.guidelines.citationStyle"}</h3><div class="ocm-pre">{$citationNotes|escape}</div></div>
				{/if}
				{if $houseStyle}
					<div class="ocm-box" style="margin-top:14px"><h3>{translate key="plugins.generic.ompCollectionManager.volumePage.houseStyle"}</h3><div class="ocm-pre">{$houseStyle|escape}</div></div>
				{/if}
			{/if}

			{if $abstract || $concept || $toc}
				<h2>{translate key="plugins.generic.ompCollectionManager.volumePage.about"}</h2>
				{if $abstract}
					<details class="ocm-fold">
						<summary>{translate key="plugins.generic.ompCollectionManager.volumePage.abstract"}</summary>
						<div class="ocm-fold-body">{$abstract|strip_unsafe_html}</div>
					</details>
				{/if}
				{if $concept}
					<details class="ocm-fold">
						<summary>{translate key="plugins.generic.ompCollectionManager.volumePage.concept"}</summary>
						<div class="ocm-fold-body ocm-pre">{$concept|strip_unsafe_html}</div>
					</details>
				{/if}
				{if $toc}
					<details class="ocm-fold">
						<summary>{translate key="plugins.generic.ompCollectionManager.volumePage.toc"}</summary>
						<ol class="ocm-toc">
							{foreach from=$toc item=entry}
								<li>
									<span class="ocm-toc-num">{$entry.number|escape}</span>
									<span class="ocm-toc-entry">
										<span class="ocm-toc-title">{$entry.title|escape}</span>
										{if $entry.authors}<span class="ocm-toc-authors">{foreach from=$entry.authors item=name name=authors}{$name|escape}{if !$smarty.foreach.authors.last}, {/if}{/foreach}</span>{/if}
									</span>
								</li>
							{/foreach}
						</ol>
					</details>
				{/if}
			{/if}
		</div>

		<aside>
			{if $editors}
				<div class="ocm-box">
					<h3>{translate key="plugins.generic.ompCollectionManager.volumePage.editors"}</h3>
					{foreach from=$editors item=editor}
						<div class="ocm-person">{$editor.name|escape}{if $editor.affiliation}<br><span class="ocm-note">{$editor.affiliation|escape}</span>{/if}</div>
					{/foreach}
					{if $messageUrl}<a class="ocm-btn" href="{$messageUrl|escape}">{translate key="plugins.generic.ompCollectionManager.volumePage.message"}</a>{/if}
				</div>
			{/if}
			{if $nextMilestone}
				<div class="ocm-box">
					<h3>{translate key="plugins.generic.ompCollectionManager.volumePage.next"}</h3>
					<div class="ocm-big">{if $nextMilestone.days == 0}{translate key="plugins.generic.ompCollectionManager.volumePage.today"}{else}{translate key="plugins.generic.ompCollectionManager.volumePage.inDays" days=$nextMilestone.days}{/if}</div>
					<div class="ocm-note">{$nextMilestone.label|escape} · {$nextMilestone.display|escape}{if $nextMilestone.isOwnDeadline} · {translate key="plugins.generic.ompCollectionManager.volumePage.yourDate"}{/if}</div>
					{if $calendarUrl}<a class="ocm-note" href="{$calendarUrl|escape}">{translate key="plugins.generic.ompCollectionManager.volumePage.calendar"}</a>{/if}
				</div>
			{/if}
			{if $files}
				<div class="ocm-box ocm-dl">
					<h3>{translate key="plugins.generic.ompCollectionManager.volumePage.downloads"}</h3>
					{foreach from=$files item=file}<a href="{$file.url|escape}">{$file.label|escape} <span class="ocm-note">.{$file.ext|escape}</span></a>{/foreach}
				</div>
			{/if}
			{if $contact}
				<div class="ocm-box">
					<h3>{translate key="plugins.generic.ompCollectionManager.volumePage.contact"}</h3>
					<div class="ocm-note ocm-pre">{$contact|escape}</div>
					{if !$editors && $messageUrl}<p><a class="ocm-btn" href="{$messageUrl|escape}">{translate key="plugins.generic.ompCollectionManager.volumePage.message"}</a></p>{/if}
				</div>
			{/if}
		</aside>
	</div>
</div>
