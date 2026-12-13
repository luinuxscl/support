<?php

namespace Luinuxscl\Support\Ai;

use App\Ai\AiErrorCategorizer;
use App\Ai\AiGateway;
use Throwable;

/**
 * Improves a support request description and suggests a short title through AiGateway.
 */
class SupportAssistant
{
    public function __construct(
        private readonly AiGateway $gateway,
        private readonly AiErrorCategorizer $categorizer,
    ) {}

    public function maxInputChars(): int
    {
        return max(1, (int) config('lnx_ai.text_assistant.max_input_chars', 8000));
    }

    public function isReady(): bool
    {
        return $this->gateway->isReady();
    }

    /**
     * @return array{status: string, category: string, text: string|null}
     */
    public function suggest(string $text): array
    {
        if (! $this->isReady()) {
            return $this->error(AiErrorCategorizer::NOT_CONFIGURED);
        }

        try {
            $agent = new SupportAssistantAgent;

            $response = $this->gateway->prompt(
                $agent,
                $this->prompt($text),
                application: 'text_assistant',
                reservedTokens: $agent->maxTokens(),
                timeout: $agent->timeout(),
            );

            return [
                'status' => 'success',
                'category' => AiErrorCategorizer::OK,
                'text' => trim($response->text),
            ];
        } catch (Throwable $exception) {
            return $this->error($this->categorizer->categorize($exception));
        }
    }

    protected function prompt(string $text): string
    {
        $instruction = 'Improve this support request and suggest a short title. Return exactly two lines: Title: <title> and Description: <improved text>. Preserve the original language. Do not invent facts, steps, causes or outcomes.';

        return $instruction."\n\n<text>\n".$text."\n</text>";
    }

    /**
     * @return array{status: string, category: string, text: string|null}
     */
    protected function error(string $category): array
    {
        return [
            'status' => 'error',
            'category' => $category,
            'text' => null,
        ];
    }
}
