import app from 'flarum/forum/app';
import PageStructure from 'flarum/forum/components/PageStructure';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';

/**
 * Before Lookout opens to everyone (setting "Open to members" off), anyone without the use
 * permission gets the forum's ordinary "page not found", so nothing of Lookout shows.
 */
export function notOpen(): boolean {
  return !app.forum.attribute('lookoutCanUse') && !app.forum.attribute('lookoutOpen');
}

export function NotOpenPage() {
  return (
    <PageStructure className="LookoutPage" sidebar={() => <IndexSidebar />}>
      <div className="container">
        <p className="Lookout-help">{app.translator.trans('core.views.error.not_found')}</p>
      </div>
    </PageStructure>
  );
}
