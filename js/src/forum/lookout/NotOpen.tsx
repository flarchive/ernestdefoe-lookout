import app from 'flarum/forum/app';
import PageStructure from 'flarum/forum/components/PageStructure';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import extractText from 'flarum/common/utils/extractText';

/**
 * Before Lookout opens to everyone (setting "Open to members" off), anyone without the use
 * permission gets the forum's ordinary "page not found", so nothing of Lookout shows.
 */
export function notOpen(): boolean {
  return !app.forum.attribute('lookoutCanUse') && !app.forum.attribute('lookoutOpen');
}

/** Called first in each page's oninit: a neutral title and breadcrumb, nothing loaded. */
export function closedPage(): boolean {
  if (!notOpen()) return false;
  const title = extractText(app.translator.trans('ernestdefoe-lookout.forum.not_found.title'));
  app.history.push('lookout-closed', title);
  app.setTitle(title);

  return true;
}

export function NotOpenPage() {
  return (
    <PageStructure className="LookoutPage" sidebar={() => <IndexSidebar />}>
      <div className="container">
        <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.not_found.text')}</p>
      </div>
    </PageStructure>
  );
}
