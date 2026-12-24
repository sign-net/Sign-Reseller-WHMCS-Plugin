<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Http\Request;
use SignNet\Tests\Support\SignNetResponses as R;

/**
 * How long the addon's pages wait for a Sign.net that takes a call and does not answer it.
 */
final class PagePatienceTest extends AdminPageTestCase
{
    private const LABELS_CALL = 'GET ' . R::LABELS;

    /**
     * @return iterable<string, array{array<string, string>, list<string>}>
     */
    public static function pages(): iterable
    {
        $package = ['page' => 'packages', 'id' => 'pkg-1'];
        $addon = ['page' => 'addons', 'id' => 'add-1'];

        yield 'Dashboard' => [['page' => 'dashboard'], [R::QUOTA_CALL, self::LABELS_CALL]];
        yield 'Packages' => [['page' => 'packages'], [R::PACKAGES_CALL]];
        yield 'a package\'s form, then the list' => [
            $package + ['action' => 'edit'],
            [R::packageCall(), R::PACKAGES_CALL],
        ];
        yield 'selling a package' => [$package + ['action' => 'product'], [R::packageCall()]];
        yield 'Add-ons' => [['page' => 'addons'], [R::ADDONS_CALL]];
        yield 'an add-on\'s form, then the list' => [$addon + ['action' => 'edit'], [R::addonCall(), R::ADDONS_CALL]];
        yield 'selling an add-on' => [$addon + ['action' => 'option'], [R::addonCall()]];
    }

    /**
     * @param array<string, string> $query
     * @param list<string> $reads
     */
    #[Test]
    #[DataProvider('pages')]
    public function aPageAsksForEachThingItShowsOnceAndWaitsBriefly(array $query, array $reads): void
    {
        $this->queueToken();
        $timedOut = new TransportException('Operation timed out', true, timedOut: true);
        $this->transport->queue(...array_fill(0, count($reads), $timedOut));

        $html = $this->get($query);

        self::assertSame([...self::FIRST_CALLS, ...$reads], $this->calls());
        self::assertSame(count($reads), substr_count($html, 'Could not reach Sign.net: Operation timed out'));
        foreach ($reads as $read) {
            self::assertSame([5, 10], self::waitOf($this->requestTo($read)));
        }
    }

    #[Test]
    public function aPageThatGetsNoAccessTokenInTimeAsksForNothingElse(): void
    {
        $this->transport->queue(new TransportException('Operation timed out', true, timedOut: true));

        $html = $this->get(['page' => 'dashboard']);

        self::assertSame([R::TOKEN_CALL], $this->calls());
        self::assertSame(3, substr_count($html, 'Operation timed out'), 'Each part of the page says why it is empty.');
    }

    #[Test]
    public function aChangeIsGivenItsTimeAndTheListAfterItIsNot(): void
    {
        $this->queueToken();
        $this->transport->queueData(['message' => 'Success']);
        $this->transport->queueData(R::packageList());

        $this->post(['page' => 'packages', 'action' => 'archive', 'id' => 'pkg-1'], []);

        self::assertSame([10, 30], self::waitOf($this->requestTo(R::updatePackageCall())));
        self::assertSame([5, 10], self::waitOf($this->requestTo(R::PACKAGES_CALL)));
    }

    /**
     * @return array{int, int} How many seconds the request might take to connect, and in all.
     */
    private static function waitOf(Request $request): array
    {
        return [$request->connectTimeoutSeconds, $request->timeoutSeconds];
    }
}
