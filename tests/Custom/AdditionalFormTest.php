<?php

namespace Behat\Mink\Tests\Driver\Custom;

use Behat\Mink\Driver\BrowserKitDriver;
use Behat\Mink\Session;
use Behat\Mink\WebAssert;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelBrowser;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class AdditionalFormTest extends TestCase
{
    public function testFormSubmissionWithDisabledSelectOptions()
    {
        $kernel = new class implements HttpKernelInterface {
            /**
             * @var list<Request>
             */
            public $requests = [];

            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                $this->requests[] = $request;

                return new Response(
                    <<<'HTML'
                    <!doctype html>
                    <body>
                        <form method="post">
                            <select name="single">
                                <option value="" disabled selected>(Please select)</option>
                                <option value="one">First choice</option>
                                <option value="two">Second choice</option>
                            </select>
                            <select name="multi" multiple>
                                <option value="" disabled selected>(Please select)</option>
                                <option value="one">First choice</option>
                                <option value="two">Second choice</option>
                                <option value="three">Third choice</option>
                            </select>
                            <button type="submit">Submit</button>
                        </form>
                    </body>
HTML
                );
            }
        };

        $driver = new BrowserKitDriver(new HttpKernelBrowser($kernel), 'http://localhost/foo/');
        $session = new Session($driver);
        $session->visit('http://localhost/foo/index.html');

        $webAssert = new WebAssert($session);

        $webAssert->fieldExists('single')->setValue('one');
        $this->assertSame(
            'one',
            $webAssert->fieldExists('single')->getValue(),
            'Should correctly set single select value'
        );

        $webAssert->fieldExists('multi')->selectOption('one', true);
        $webAssert->fieldExists('multi')->selectOption('three', true);
        $this->assertSame(
            // This looks unusual, but it is correct browser behaviour: selecting more options in a multi-select does
            // not clear the `selected` status on a previously selected option, even if it is disabled.
            // The `disabled` filtering happens at the point of selecting submittable elements for submission.
            ['', 'one', 'three'],
            $webAssert->fieldExists('multi')->getValue(),
            'Should correctly set multi select value'
        );

        $button = $webAssert->elementExists('css', 'button');
        $button->click();

        $this->assertCount(2, $kernel->requests);
        $request = array_pop($kernel->requests);

        $this->assertSame(
            [
                'single' => 'one',
                'multi' => ['one', 'three'],
            ],
            $request->request->all(),
            'Should submit correct form values'
        );
    }
}
