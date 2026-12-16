<?php

namespace XD\AttendableEvents\Extension;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Extension;
use SilverStripe\Security\Security;
use SilverStripe\Security\SecurityToken;
use XD\AttendableEvents\Forms\AttendForm;

class EventControllerExtension extends Extension
{
    private static $allowed_actions = [
        'AttendForm',
        'unattend',
    ];

    public function getAttendableDates()
    {
        return $this->owner->getUpcomingDates();
    }

    public function AttendForm()
    {
        return new AttendForm($this->owner);
    }

    /**
     * unattend/<date id>/<member id>: sign off yourself, or a member you may sign up (see
     * AttendForm::getMembers()). The link carries a security token, see getUnattendLink().
     */
    public function unattend(HTTPRequest $request)
    {
        $controller = $this->owner;

        if (!($member = Security::getCurrentUser()) || !$member->exists()) {
            return Security::permissionFailure($this->owner, 'U moet ingelogd zijn om uzelf af te melden voor dit event');
        }

        if (!SecurityToken::inst()->checkRequest($request)) {
            return $controller->httpError(400, 'Deze link is verlopen. Ga terug, vernieuw de pagina en probeer het opnieuw.');
        }

        // updateMembers() may replace the list, so always allow the current user as well.
        $allowedIds = array_merge([$member->ID], $controller->AttendForm()->getMembers()->column('ID'));
        $memberId = (int)($request->param('OtherID') ?: $member->ID);
        if (!in_array($memberId, array_map('intval', $allowedIds), true)) {
            return $controller->httpError(403, 'U kunt deze deelnemer niet afmelden.');
        }

        $dateTime = $controller->DateTimes()->byID((int)$request->param('ID'));
        if ($dateTime) {
            // Delete the sign-up itself; removing it from the list would leave the personal data behind.
            foreach ($dateTime->Attendees()->filter('MemberID', $memberId) as $attendance) {
                $attendance->delete();
            }
        }

        return $controller->redirectBack();
    }
}
