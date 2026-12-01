{include file="frontend/components/header.tpl" pageTitle="plugins.generic.ompCollectionManager.proposals.sentTitle"}

<h1>{translate key="plugins.generic.ompCollectionManager.proposals.sentTitle"}</h1>
<p>{translate key="plugins.generic.ompCollectionManager.proposals.sentIntro" sentCount=$sentCount}</p>

{if $suppressed}
	<p>{translate key="plugins.generic.ompCollectionManager.proposals.suppressed"}</p>
{/if}

<p><a href="{url page="ompCollectionManager" op="proposals"}">{translate key="plugins.generic.ompCollectionManager.proposals.back"}</a></p>

{include file="frontend/components/footer.tpl"}
