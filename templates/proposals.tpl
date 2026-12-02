{**
 * templates/proposals.tpl
 *
 * Press managers: every proposal with its phase; decide on open proposals,
 * open the chapters board of accepted ones.
 *}
{include file="frontend/components/header.tpl" pageTitle="plugins.generic.ompCollectionManager.proposals.title"}
{include file=$ocmStyles}

<div class="page ocm">
	<h1>{translate key="plugins.generic.ompCollectionManager.proposals.title"}</h1>

	{if empty($proposals)}
		<p>{translate key="plugins.generic.ompCollectionManager.proposals.empty"}</p>
	{else}
		<table class="ocm-table">
			<thead>
				<tr>
					<th>{translate key="plugins.generic.ompCollectionManager.proposals.columnTitle"}</th>
					<th>{translate key="plugins.generic.ompCollectionManager.proposals.columnPhase"}</th>
					<th>{translate key="plugins.generic.ompCollectionManager.proposals.columnChapters"}</th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				{foreach from=$proposals item=proposal}
					<tr>
						<td>{if $proposal.boardUrl}<a href="{$proposal.boardUrl|escape}">{$proposal.title|escape}</a>{else}{$proposal.title|escape}{/if}</td>
						<td><span class="ocm-pill">{$proposal.phaseLabel|escape}</span></td>
						<td>{$proposal.chapterCount}</td>
						<td>
							{if $proposal.canDecide}
								<form method="post">
									{csrf}
									<input type="hidden" name="proposalId" value="{$proposal.id}">
									<input type="text" name="decisionNote" aria-label="{translate key='plugins.generic.ompCollectionManager.proposals.notePlaceholder'}" placeholder="{translate key='plugins.generic.ompCollectionManager.proposals.notePlaceholder'|escape}">
									<button type="submit" class="ocm-btn pri" formaction="{url page="ompCollectionManager" op="accept"}">{translate key="plugins.generic.ompCollectionManager.proposals.accept"}</button>
									<button type="submit" class="ocm-btn red" formaction="{url page="ompCollectionManager" op="decline"}">{translate key="plugins.generic.ompCollectionManager.proposals.decline"}</button>
								</form>
							{elseif $proposal.boardUrl}
								<a class="ocm-btn" href="{$proposal.boardUrl|escape}">{translate key="plugins.generic.ompCollectionManager.proposals.board"}</a>
							{/if}
						</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
	{/if}
</div>

{include file="frontend/components/footer.tpl"}
