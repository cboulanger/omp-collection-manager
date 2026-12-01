{include file="frontend/components/header.tpl" pageTitle="plugins.generic.ompCollectionManager.proposals.title"}

<h1>{translate key="plugins.generic.ompCollectionManager.proposals.title"}</h1>

{if empty($proposals)}
	<p>{translate key="plugins.generic.ompCollectionManager.proposals.empty"}</p>
{else}
	<table class="pkpTable">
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
					<td>{$proposal.title|escape}</td>
					<td>{$proposal.phase|escape}</td>
					<td>{$proposal.chapterCount}</td>
					<td>
						{if $proposal.canAccept}
							<form method="post" action="{url page="ompCollectionManager" op="accept"}">
								{csrf}
								<input type="hidden" name="proposalId" value="{$proposal.id}">
								<input type="text" name="decisionNote" placeholder="{translate key='plugins.generic.ompCollectionManager.proposals.notePlaceholder'|escape}">
								<button type="submit">{translate key="plugins.generic.ompCollectionManager.proposals.accept"}</button>
							</form>
						{/if}
					</td>
				</tr>
			{/foreach}
		</tbody>
	</table>
{/if}

{include file="frontend/components/footer.tpl"}
