{**
 * templates/setupAccount.tpl
 *
 * First visit of the one-click link: choose a username and password, or decline.
 *}
{include file="frontend/components/header.tpl" pageTitleTranslated=$chapterTitle}
{include file=$ocmStyles}

<div class="page ocm page_chapter_setup">
	<p class="ocm-note">{$bookTitle|escape}</p>
	<h1>{$chapterTitle|escape}</h1>
	{if $deadline}<p class="ocm-sub">{translate key="plugins.generic.ompCollectionManager.chapter.deadline"}: <strong>{$deadline|escape}</strong></p>{/if}
	<p>{translate key="plugins.generic.ompCollectionManager.chapter.setup.intro"}</p>
	{if $volumePageUrl}<p><a href="{$volumePageUrl|escape}">{translate key="plugins.generic.ompCollectionManager.volumePage.linkBeforeSetup"}</a></p>{/if}

	{if $error}
		<div class="ocm-notice err">{$error|escape}</div>
	{/if}

	<form method="post" action="{url page="ompCollectionManager" op="chapter" path=$chapterKey}">
		{csrf}
		<div class="cmp_form">
			<div class="fields">
				<div class="field">
					<label for="givenName">{translate key="user.givenName"}</label>
					<input type="text" name="givenName" id="givenName" value="" required>
				</div>
				<div class="field">
					<label for="familyName">{translate key="user.familyName"}</label>
					<input type="text" name="familyName" id="familyName" value="" required>
				</div>
				<div class="field">
					<label for="username">{translate key="user.username"}</label>
					<input type="text" name="username" id="username" value="" required>
				</div>
				<div class="field">
					<label for="password">{translate key="user.password"}</label>
					<input type="password" name="password" id="password" value="" required>
				</div>
			</div>
			<div class="buttons">
				<button type="submit" class="submit">{translate key="plugins.generic.ompCollectionManager.chapter.setup.submit"}</button>
			</div>
		</div>
	</form>

	<form class="ocm-inline" method="post" action="{url page="ompCollectionManager" op="chapterRespond" path=$chapterKey}">
		{csrf}<input type="hidden" name="response" value="decline">
		<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.chapter.declineIntro"}
			<button type="submit" class="ocm-btn red">{translate key="plugins.generic.ompCollectionManager.chapter.decline"}</button></p>
	</form>
</div>

{include file="frontend/components/footer.tpl"}
