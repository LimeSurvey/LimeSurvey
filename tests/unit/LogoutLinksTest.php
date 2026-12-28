<?php

namespace ls\tests;

/**
 * The links to log out also remove the survey data the React editor stored in the browser (issue #21008).
 */
class LogoutLinksTest extends TestBaseClass
{
    /**
     * The pages of ComfortUpdate that end with a logout.
     *
     * @return array<string, array<string>> The names of the views
     */
    public function updaterPages(): array
    {
        return [
            'update complete' => ['_final'],
            'ComfortUpdate updated' => ['_updater_updated'],
        ];
    }

    /**
     * The link removes the data, and still leads to the logout.
     *
     * @dataProvider updaterPages
     * @param string $view The name of the view
     * @return void
     */
    public function testUpdaterLinkRemovesTheEditorData(string $view): void
    {
        $originalController = App()->getController();
        $controller = new \CController('admin');
        App()->setController($controller);
        try {
            $html = $controller->renderPartial(
                '/admin/update/updater/steps/' . $view,
                ['destinationBuild' => '1'],
                true
            );
        } finally {
            App()->setController($originalController);
        }

        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR);
        $link = $document->getElementById('backToMainMenu');
        $this->assertStringContainsString('logout', $link->getAttribute('href'));
        $this->assertStringContainsString(
            "removeItem('REACT_QUERY_OFFLINE_CACHE')",
            $link->getAttribute('onclick')
        );
    }
}
