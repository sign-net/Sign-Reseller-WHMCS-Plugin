<?php

declare(strict_types=1);

namespace SignNet\Whmcs\People;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\AddedPeople;
use SignNet\ResellerApi\Model\AddedPerson;
use SignNet\ResellerApi\Model\NewPerson;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Support\Notice;
use SignNet\Whmcs\Support\Submitted;
use SignNet\Whmcs\Support\Texts;

/**
 * The forms that change who is on a portal, the same for a customer as for an administrator: add a person, check a
 * pasted list and then add it, remove a person, and send someone another set-password email.
 */
final class PeopleForm
{
    public const ADD = 'add';
    public const CHECK_LIST = 'check_list';
    public const ADD_LIST = 'add_list';
    public const REMOVE = 'remove';
    public const INVITE = 'invite';

    /**
     * Sign.net takes about a quarter of a second over each new person, and a web server may give up on a page after
     * a minute.
     */
    private const MOST_AT_ONCE = 100;

    /** A list of wrong lines is shown to be corrected, not read out in full. */
    private const UNREADABLE_LINES_SHOWN = 10;

    /**
     * @param int|null $seats How many people the portal may have in all; null leaves that to Sign.net.
     * @param bool $mayAddAdministrators Whether a person may be made an administrator of the portal.
     * @param int $clientId Whose service the portal is.
     * @param Texts $texts What to say it in.
     */
    public function __construct(
        private readonly PortalPeople $people,
        private readonly ServiceLink $link,
        private readonly ?int $seats,
        private readonly bool $mayAddAdministrators,
        private readonly int $clientId,
        private readonly Texts $texts = new Texts(),
    ) {
    }

    /**
     * @param array<mixed> $form
     *
     * @throws ApiException
     */
    public function submit(array $form): PeopleAnswer
    {
        try {
            return match (Submitted::text($form, 'do')) {
                self::ADD => $this->add($form),
                self::CHECK_LIST => $this->checkList(PastedPeople::parse(Submitted::text($form, 'list'))),
                self::ADD_LIST => $this->addAll(PastedPeople::parse(Submitted::text($form, 'list'))->people),
                self::REMOVE => $this->remove(Submitted::text($form, 'user')),
                self::INVITE => $this->invite(Submitted::text($form, 'user')),
                default => new PeopleAnswer(),
            };
        } catch (PeopleException $refusal) {
            return new PeopleAnswer([Notice::notDone($refusal->in($this->texts))], keepsForm: true);
        }
    }

    /**
     * @param array<mixed> $form
     */
    private function add(array $form): PeopleAnswer
    {
        return $this->addAll([new NewPerson(
            Submitted::text($form, 'email'),
            Submitted::text($form, 'first_name'),
            Submitted::text($form, 'last_name'),
            $this->mayAddAdministrators && Submitted::text($form, 'is_admin') !== '',
        )]);
    }

    private function checkList(PastedPeople $pasted): PeopleAnswer
    {
        self::requireSome($pasted->people);
        if ($this->seats !== null) {
            $this->people->requireSeats($pasted->people, $this->seats);
        }

        return new PeopleAnswer(
            $pasted->unreadable === [] ? [] : [$this->leftOut($pasted->unreadable)],
            $pasted->people,
        );
    }

    /**
     * @param list<string> $lines
     */
    private function leftOut(array $lines): Notice
    {
        $more = count($lines) - self::UNREADABLE_LINES_SHOWN;

        return Notice::partly(
            $this->texts->get('signnet_people_left_out'),
            ...array_slice($lines, 0, self::UNREADABLE_LINES_SHOWN),
            ...($more > 0 ? [$this->texts->get('signnet_people_left_out_more', ['count' => $more])] : []),
        );
    }

    /**
     * @param list<NewPerson> $people
     */
    private function addAll(array $people): PeopleAnswer
    {
        self::requireSome($people);
        $added = $this->people->add($people, $this->seats);
        $this->logAdded($added);
        $done = AddedPeopleNotice::done($added, $this->texts);
        $notDone = AddedPeopleNotice::notDone($added, $this->texts);

        return new PeopleAnswer(
            [
                ...($done === [] ? [] : [Notice::done(...$done)]),
                ...($notDone === [] ? [] : [Notice::notDone(...$notDone)]),
            ],
            keepsForm: $done === [],
        );
    }

    private function remove(string $userId): PeopleAnswer
    {
        $person = $this->people->find($userId);
        $this->people->remove($person->userId);
        $this->log($person->email . ' removed from');

        return new PeopleAnswer([Notice::done(
            $this->texts->get('signnet_people_removed', ['email' => $person->email]),
        )]);
    }

    private function invite(string $userId): PeopleAnswer
    {
        $person = $this->people->find($userId);
        $this->people->invite($person->userId);
        $this->log('set-password email sent again to ' . $person->email . ' of');

        return new PeopleAnswer([Notice::done(
            $this->texts->get('signnet_people_invited', ['email' => $person->email]),
        )]);
    }

    /**
     * @param list<NewPerson> $people
     */
    private static function requireSome(array $people): void
    {
        if ($people === []) {
            throw PeopleException::nobodyListed();
        }
        if (count($people) > self::MOST_AT_ONCE) {
            throw PeopleException::tooMany(self::MOST_AT_ONCE);
        }
    }

    private function logAdded(AddedPeople $added): void
    {
        $changes = [];
        foreach ($added->people as $person) {
            if ($person->outcome === null || $person->outcome === AddedPerson::ALREADY_SEATED) {
                continue;
            }
            $changes[match (true) {
                $person->outcome === AddedPerson::MADE_ADMIN => 'made an administrator of',
                $person->isAdmin => 'added as an administrator to',
                default => 'added to',
            }][] = $person->email;
        }
        foreach ($changes as $change => $emails) {
            $this->log(implode(', ', $emails) . ' ' . $change);
        }
    }

    private function log(string $what): void
    {
        logActivity(sprintf(
            'Sign.net: %s the portal %s (service #%d).',
            $what,
            $this->link->hostname,
            $this->link->serviceId,
        ), $this->clientId);
    }
}
