{include file="frontend/components/header.tpl" pageTitle="plugins.generic.ompCollectionManager.proposals.acceptedTitle"}

<h1>{translate key="plugins.generic.ompCollectionManager.proposals.acceptedTitle"}</h1>
<p>{translate key="plugins.generic.ompCollectionManager.proposals.acceptedIntro" chapterCount=$chapterCount}</p>

{if empty($links)}
	<p>{translate key="plugins.generic.ompCollectionManager.proposals.noNewLinks"}</p>
{else}
	<ul>
		{foreach from=$links item=link}
			<li><a href="{$link.url|escape}">{$link.url|escape}</a></li>
		{/foreach}
	</ul>
{/if}

<form method="post" action="{url page="ompCollectionManager" op="send"}">
	{csrf}
	<input type="hidden" name="proposalId" value="{$proposalId|escape}">
	<p>{translate key="plugins.generic.ompCollectionManager.proposals.sendIntro"}</p>
	<button type="submit">{translate key="plugins.generic.ompCollectionManager.proposals.send"}</button>
</form>

<p><a href="{url page="ompCollectionManager" op="proposals"}">{translate key="plugins.generic.ompCollectionManager.proposals.back"}</a></p>

{include file="frontend/components/footer.tpl"}
