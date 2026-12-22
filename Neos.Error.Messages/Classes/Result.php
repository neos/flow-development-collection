<?php

namespace Neos\Error\Messages;

/*
 * This file is part of the Neos.Error.Messages package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

/**
 * Result object for operations dealing with objects, such as the Property Mapper or the Validators.
 *
 * @api
 */
class Result
{
    /**
     * @var array<Error>
     */
    protected $errors = [];

    /**
     * Caches the existence of errors
     * @var boolean
     */
    protected $errorsExist = false;

    /**
     * @var array<Warning>
     */
    protected $warnings = [];

    /**
     * Caches the existence of warning
     * @var boolean
     */
    protected $warningsExist = false;

    /**
     * @var array<Notice>
     */
    protected $notices = [];

    /**
     * Caches the existence of notices
     * @var boolean
     */
    protected $noticesExist = false;

    /**
     * The result objects for the sub properties
     *
     * @var array<Result>
     */
    protected $propertyResults = [];

    /**
     * @var Result
     */
    protected $parent = null;

    /**
     * Injects the parent result and propagates the
     * cached error states upwards
     *
     * @param Result $parent
     * @return void
     */
    public function setParent(Result $parent)
    {
        if ($this->parent !== $parent) {
            $this->parent = $parent;
            if ($this->hasErrors()) {
                $parent->setErrorsExist();
            }
            if ($this->hasWarnings()) {
                $parent->setWarningsExist();
            }
            if ($this->hasNotices()) {
                $parent->setNoticesExist();
            }
        }
    }

    /**
     * Add an error to the current Result object
     *
     * @param Error $error
     * @return void
     * @api
     */
    public function addError(Error $error)
    {
        $this->errors[] = $error;
        $this->setErrorsExist();
    }

    /**
     * Add a warning to the current Result object
     *
     * @param Warning $warning
     * @return void
     * @api
     */
    public function addWarning(Warning $warning)
    {
        $this->warnings[] = $warning;
        $this->setWarningsExist();
    }

    /**
     * Add a notice to the current Result object
     *
     * @param Notice $notice
     * @return void
     * @api
     */
    public function addNotice(Notice $notice)
    {
        $this->notices[] = $notice;
        $this->setNoticesExist();
    }

    /**
     * Get all errors in the current Result object (non-recursive)
     *
     * @template T of Error
     * @param class-string<T>|null $messageTypeFilter if specified only errors implementing the given class are returned
     * @return array<Error>
     * @api
     */
    public function getErrors(?string $messageTypeFilter = null): array
    {
        return $this->filterMessages($this->errors, $messageTypeFilter ?: Error::class);
    }

    /**
     * Get all warnings in the current Result object (non-recursive)
     *
     * @template T of Warning
     * @param class-string<T>|null $messageTypeFilter if specified only warnings implementing the given class are returned
     * @return array<Warning>
     * @api
     */
    public function getWarnings(?string $messageTypeFilter = null): array
    {
        return $this->filterMessages($this->warnings, $messageTypeFilter ?: Warning::class);
    }

    /**
     * Get all notices in the current Result object (non-recursive)
     *
     * @template T of Notice
     * @param class-string<T>|null $messageTypeFilter if specified only notices implementing the given class are returned
     * @return array<Notice>
     * @api
     */
    public function getNotices(?string $messageTypeFilter = null): array
    {
        return $this->filterMessages($this->notices, $messageTypeFilter ?: Notice::class);
    }

    /**
     * Get the first error object of the current Result object (non-recursive)
     *
     * @template T of Error
     * @param class-string<T>|null $messageTypeFilter if specified only errors implementing the given class are considered
     * @return ($messageTypeFilter is null ? Error|false : T|false)
     * @api
     */
    public function getFirstError(?string $messageTypeFilter = null)
    {
        /** @var array<Error> $matchingErrors */
        $matchingErrors = $this->filterMessages($this->errors, $messageTypeFilter);
        reset($matchingErrors);
        return current($matchingErrors);
    }

    /**
     * Get the first warning object of the current Result object (non-recursive)
     *
     * @template T of Warning
     * @param ?class-string<T> $messageTypeFilter if specified only warnings implementing the given class are considered
     * @return ($messageTypeFilter is null ? Warning|false : T|false)
     * @api
     */
    public function getFirstWarning(?string $messageTypeFilter = null)
    {
        /** @var array<Warning> $matchingWarnings */
        $matchingWarnings = $this->filterMessages($this->warnings, $messageTypeFilter);
        reset($matchingWarnings);
        return current($matchingWarnings);
    }

    /**
     * Get the first notice object of the current Result object (non-recursive)
     *
     * @template T of Notice
     * @param ?class-string<T> $messageTypeFilter if specified only notices implementing the given class are considered
     * @return ($messageTypeFilter is null ? Notice|false : T|false)
     * @api
     */
    public function getFirstNotice(?string $messageTypeFilter = null)
    {
        /** @var array<Notice> $matchingNotices */
        $matchingNotices = $this->filterMessages($this->notices, $messageTypeFilter);
        reset($matchingNotices);
        return current($matchingNotices);
    }

    /**
     * Return a Result object for the given property path. This is
     * a fluent interface, so you will probably use it like:
     * $result->forProperty('foo.bar')->getErrors() -- to get all errors
     * for property "foo.bar"
     *
     * @param string $propertyPath
     * @return Result
     * @api
     */
    public function forProperty(?string $propertyPath = null): Result
    {
        if ($propertyPath === '' || $propertyPath === null) {
            return $this;
        }
        if (strpos($propertyPath, '.') !== false) {
            return $this->recurseThroughResult(explode('.', $propertyPath));
        }
        if (!isset($this->propertyResults[$propertyPath])) {
            $newResult = new Result();
            $newResult->setParent($this);
            $this->propertyResults[$propertyPath] = $newResult;
        }
        return $this->propertyResults[$propertyPath];
    }

    /**
     * Internal use only!
     *
     * @param array<string> $pathSegments
     * @return Result
     */
    public function recurseThroughResult(array $pathSegments): Result
    {
        if (count($pathSegments) === 0) {
            return $this;
        }

        $propertyName = array_shift($pathSegments);

        if (!isset($this->propertyResults[$propertyName])) {
            $newResult = new Result();
            $newResult->setParent($this);
            $this->propertyResults[$propertyName] = $newResult;
        }

        $result = $this->propertyResults[$propertyName];
        return $result->recurseThroughResult($pathSegments);
    }

    /**
     * Does the current Result object have Errors? (Recursively)
     *
     * @return boolean
     * @api
     */
    public function hasErrors(): bool
    {
        return $this->errorsExist;
    }

    /**
     * Sets the error cache to true and propagates the information
     * upwards the Result-Object Tree
     *
     * @return void
     */
    protected function setErrorsExist()
    {
        $this->errorsExist = true;
        if ($this->parent !== null) {
            $this->parent->setErrorsExist();
        }
    }

    /**
     * Does the current Result object have Warnings? (Recursively)
     *
     * @return boolean
     * @api
     */
    public function hasWarnings(): bool
    {
        return $this->warningsExist;
    }

    /**
     * Sets the warning cache to true and propagates the information
     * upwards the Result-Object Tree
     *
     * @return void
     */
    protected function setWarningsExist()
    {
        $this->warningsExist = true;
        if ($this->parent !== null) {
            $this->parent->setWarningsExist();
        }
    }

    /**
     * Does the current Result object have Notices? (Recursively)
     *
     * @return boolean
     * @api
     */
    public function hasNotices()
    {
        return $this->noticesExist;
    }

    /**
     * Sets the notices cache to true and propagates the information
     * upwards the Result-Object Tree
     *
     * @return void
     */
    protected function setNoticesExist()
    {
        $this->noticesExist = true;
        if ($this->parent !== null) {
            $this->parent->setNoticesExist();
        }
    }


    /**
     * Does the current Result object have Notices, Errors or Warnings? (Recursively)
     *
     * @return bool
     */
    public function hasMessages(): bool
    {
        return $this->errorsExist || $this->noticesExist || $this->warningsExist;
    }

    /**
     * Get a list of all Error objects recursively. The result is an array,
     * where the key is the property path where the error occurred, and the
     * value is a list of all errors (stored as array)
     *
     * @return array<string, array<int, Error>>
     * @api
     */
    public function getFlattenedErrors(): array
    {
        $result = [];
        $this->flattenTree('errors', $result);
        return $result;
    }

    /**
     * Get a list of all Error objects recursively. The result is an array,
     * where the key is the property path where the error occurred, and the
     * value is a list of all errors (stored as array)
     *
     * @template T of Error
     * @param class-string<T> $type
     * @return array<string, array<int, T>>
     * @api
     */
    public function getFlattenedErrorsOfType(string $type): array
    {
        $result = [];
        $this->flattenTree('errors', $result, [], $type);
        return $result;
    }

    /**
     * Get a list of all Warning objects recursively. The result is an array,
     * where the key is the property path where the warning occurred, and the
     * value is a list of all warnings (stored as array)
     *
     * @return array<string, array<int, Warning>>
     * @api
     */
    public function getFlattenedWarnings(): array
    {
        $result = [];
        $this->flattenTree('warnings', $result);
        return $result;
    }

    /**
     * Get a list of all Notice objects recursively. The result is an array,
     * where the key is the property path where the notice occurred, and the
     * value is a list of all notices (stored as array)
     *
     * @return array<string, array<int, Notice>>
     * @api
     */
    public function getFlattenedNotices(): array
    {
        $result = [];
        $this->flattenTree('notices', $result);
        return $result;
    }

    /**
     * Flatten a tree of Result objects, based on a certain property.
     *
     * @template T of Message
     * @param string $propertyName
     * @param array<mixed> $result The current result to be flattened
     * @param array<string> $level The property path in the format array('level1', 'level2', ...) for recursion
     * @param ?class-string<T> $messageTypeFilter $messageTypeFilter If specified only messages implementing the given class name are taken into account
     * @return void
     */
    public function flattenTree(string $propertyName, array &$result, array $level = [], ?string $messageTypeFilter = null)
    {
        if (count($this->$propertyName) > 0) {
            $propertyPath = implode('.', $level);
            $result[$propertyPath] = $this->filterMessages($this->$propertyName, $messageTypeFilter);
        }
        foreach ($this->propertyResults as $subPropertyName => $subResult) {
            array_push($level, $subPropertyName);
            $subResult->flattenTree($propertyName, $result, $level, $messageTypeFilter);
            array_pop($level);
        }
    }

    /**
     * @template T of Message
     * @param array<Message> $messages an array of Message instances to filter
     * @param ?class-string<T> $messageTypeFilter If specified only messages implementing the given class name are taken into account
     * @return ($messageTypeFilter is null ? array<Message> : array<T>) array the filtered message instances
     */
    protected function filterMessages(array $messages, ?string $messageTypeFilter = null): array
    {
        if ($messageTypeFilter === null) {
            return $messages;
        }
        return array_filter($messages, function (Message $message) use ($messageTypeFilter) {
            return $message instanceof $messageTypeFilter;
        });
    }

    /**
     * Merge the given Result object into this one.
     *
     * @param Result $otherResult
     * @return void
     * @api
     */
    public function merge(Result $otherResult)
    {
        if ($otherResult->errorsExist) {
            $this->mergeProperty($otherResult, 'getErrors', 'addError');
        }
        if ($otherResult->warningsExist) {
            $this->mergeProperty($otherResult, 'getWarnings', 'addWarning');
        }
        if ($otherResult->noticesExist) {
            $this->mergeProperty($otherResult, 'getNotices', 'addNotice');
        }

        foreach ($otherResult->getSubResults() as $subPropertyName => $subResult) {
            if (array_key_exists($subPropertyName, $this->propertyResults) && $this->propertyResults[$subPropertyName]->hasMessages()) {
                $this->forProperty($subPropertyName)->merge($subResult);
            } else {
                $this->propertyResults[$subPropertyName] = $subResult;
                $subResult->setParent($this);
            }
        }
    }

    /**
     * Merge a single property from the other result object.
     *
     * @param Result $otherResult
     * @param string $getterName
     * @param string $adderName
     * @return void
     */
    protected function mergeProperty(Result $otherResult, string $getterName, string $adderName)
    {
        foreach ($otherResult->$getterName() as $messageInOtherResult) {
            $this->$adderName($messageInOtherResult);
        }
    }

    /**
     * Get a list of all sub Result objects available.
     *
     * @return array<Result>
     */
    public function getSubResults(): array
    {
        return $this->propertyResults;
    }

    /**
     * Clears the result
     *
     * @return void
     */
    public function clear()
    {
        $this->errors = [];
        $this->notices = [];
        $this->warnings = [];

        $this->warningsExist = false;
        $this->noticesExist = false;
        $this->errorsExist = false;

        $this->propertyResults = [];
    }
}
