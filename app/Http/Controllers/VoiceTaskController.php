<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class VoiceTaskController extends Controller
{
    public function transcribe(Request $request)
    {
        $request->validate([
            'audio' => 'required|file|mimes:wav,mp3,m4a,webm,ogg|max:25600', // 25MB
        ]);

        $audioFile = $request->file('audio');

        // Отправляем в Groq Whisper API
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . env('GROQ_API_KEY'),
        ])->attach(
            'file',
            file_get_contents($audioFile->getRealPath()),
            $audioFile->getClientOriginalName()
        )->post('https://api.groq.com/openai/v1/audio/transcriptions', [
            'model' => 'whisper-large-v3',
            'language' => 'ru', // Указываем русский для лучшей точности
            'response_format' => 'json',
        ]);

        if (!$response->successful()) {
            return response()->json([
                'error' => 'Ошибка транскрибации',
                'details' => $response->json()
            ], 500);
        }

        $transcription = $response->json();
        $text = $transcription['text'] ?? '';

        // Теперь превращаем текст в структурированный JSON
        $structuredJson = $this->structureTaskWithLLM($text);

        return response()->json([
            'success' => true,
            'raw_text' => $text,
            'structured_task' => $structuredJson,
        ]);
    }

    private function structureTaskWithLLM(string $text): array
    {
        // Используем бесплатную LLM от Groq для структурирования
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . env('GROQ_API_KEY'),
            'Content-Type' => 'application/json',
        ])->post('https://api.groq.com/openai/v1/chat/completions', [
            'model' => 'llama-3.3-70b-versatile', // Тоже бесплатно!
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'Ты — помощник, который преобразует голосовые задания в структурированный JSON. Извлеки: title (заголовок), description (описание), priority (low/medium/high), deadline (если указан), tags (массив тегов). Верни ТОЛЬКО валидный JSON без пояснений.'
                ],
                [
                    'role' => 'user',
                    'content' => $text
                ]
            ],
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0.3,
        ]);

        if (!$response->successful()) {
            // Fallback: возвращаем простой JSON с текстом
            return [
                'title' => 'Голосовое задание',
                'description' => $text,
                'priority' => 'medium',
                'tags' => [],
            ];
        }

        $content = $response->json('choices.0.message.content');

        return json_decode($content, true) ?? [
            'title' => 'Голосовое задание',
            'description' => $text,
            'priority' => 'medium',
            'tags' => [],
        ];
    }
}
