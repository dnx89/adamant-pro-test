<?php

declare(strict_types=1);

namespace App\Validator;

use App\Exception\InvalidRequest;
use App\Formatter\ViolationMessages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsTargetedValueResolver;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Fills a controller argument marked `#[MapRequestPayload(resolver: RequestValidator::class)]` from
 * the JSON body, or one marked `#[MapQueryString(resolver: …)]` from the query, with the argument's
 * DTO, and checks it against the DTO's rules. A value of the wrong type or breaking a rule, and a
 * field the DTO does not have, are refused with `InvalidRequest`. An empty body or query leaves the
 * argument's default value.
 */
#[AsTargetedValueResolver]
final class RequestValidator implements ValueResolverInterface
{
    public function __construct(
        private readonly SerializerInterface&DenormalizerInterface $serializer,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * @return iterable<object>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $query = $argument->getAttributesOfType(MapQueryString::class, ArgumentMetadata::IS_INSTANCEOF)[0] ?? null;
        $payload = $argument->getAttributesOfType(MapRequestPayload::class, ArgumentMetadata::IS_INSTANCEOF)[0] ?? null;
        $type = $argument->getType();
        if ($type === null || ($query === null && $payload === null)) {
            return [];
        }

        try {
            if ($query !== null) {
                $data = $request->query->all();
                if ($data === []) {
                    return [];
                }
                // query values are strings; the csv format lets the serializer turn "3" into an int
                $dto = $this->serializer->denormalize($data, $type, 'csv', $query->serializationContext);
                $groups = $query->validationGroups;
            } else {
                $data = $request->getContent();
                if ($data === '') {
                    return [];
                }
                $dto = $this->serializer->deserialize($data, $type, 'json', $payload->serializationContext);
                $groups = $payload->validationGroups;
            }
        } catch (NotNormalizableValueException $exception) {
            throw new InvalidRequest([(string) $exception->getPath() => ViolationMessages::WRONG_TYPE]);
        } catch (ExtraAttributesException $exception) {
            throw new InvalidRequest(array_fill_keys($exception->getExtraAttributes(), ViolationMessages::UNKNOWN_FIELD));
        }

        $fields = [];
        foreach ($this->validator->validate($dto, null, $groups) as $violation) {
            $fields[$violation->getPropertyPath()] = (string) $violation->getMessage();
        }
        if ($fields !== []) {
            throw new InvalidRequest($fields);
        }

        return [$dto];
    }
}
