{* Tab bar of a volume in the dashboard: Chapters | Volume page | Settings *}
<nav class="ocm-tabs">
	{foreach from=$tabs item=tab}<a href="{$tab.url|escape}"{if $tab.current} class="on" aria-current="page"{/if}>{$tab.label|escape}</a>{/foreach}
</nav>
