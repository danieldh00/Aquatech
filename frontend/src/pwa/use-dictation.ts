import { onBeforeUnmount, ref, type Ref } from 'vue'

/**
 * Speaking instead of typing in the mobile app (Melding: TAK-0036, TAK-0343): the browser's own speech recognition
 * (Chrome on Android, Safari on iOS), Dutch, no paid service. The transcript is appended to the text in the field, which
 * stays an ordinary field the user can edit or type in. Where the browser has no recognition `supported` is false: the
 * screen hides its microphone button and the keyboard's own dictation still works.
 */
interface Recognition {
  lang: string
  interimResults: boolean
  onresult: ((event: { results: ArrayLike<ArrayLike<{ transcript: string }>> }) => void) | null
  onend: (() => void) | null
  start(): void
  stop(): void
}
type RecognitionConstructor = new () => Recognition

function recognitionOf(): RecognitionConstructor | undefined {
  const speechWindow = window as unknown as { SpeechRecognition?: RecognitionConstructor; webkitSpeechRecognition?: RecognitionConstructor }
  return speechWindow.SpeechRecognition ?? speechWindow.webkitSpeechRecognition
}

export function useDictation(text: Ref<string>): { supported: boolean; listening: Ref<boolean>; toggle: () => void } {
  const Speech = recognitionOf()
  const listening = ref(false)
  let recognition: Recognition | null = null

  function toggle(): void {
    if (Speech === undefined) return
    if (listening.value) {
      recognition?.stop()
      return
    }
    recognition = new Speech()
    recognition.lang = 'nl-NL'
    recognition.interimResults = false
    const before = text.value.trim()
    recognition.onresult = (event) => {
      const spoken = Array.from(event.results).map((result) => result[0]?.transcript ?? '').join(' ').trim()
      text.value = before === '' ? spoken : `${before} ${spoken}`
    }
    recognition.onend = () => { listening.value = false }
    listening.value = true
    recognition.start()
  }

  onBeforeUnmount(() => { recognition?.stop() })

  return { supported: Speech !== undefined, listening, toggle }
}
