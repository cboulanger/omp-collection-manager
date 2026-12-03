{**
 * templates/volumeAbout.tpl
 *
 * The volume page as a chapter author sees it, reached through their chapter link.
 *}
{include file="frontend/components/header.tpl" pageTitleTranslated=$bookTitle}
{include file=$ocmStyles}
{include file=$volumeStyles}

<div class="page ocm">
	{include file=$volumeContent}
</div>

{include file="frontend/components/footer.tpl"}
