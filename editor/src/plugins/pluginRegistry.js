import { PLUGIN_SLOTS } from './slots'

// TEMPORARY for a local browser test of PoC AT-2387, DON'T COMMIT: CE registers nothing here. Shows the question
// type 'demo_text' of the local test plugin plugins/DemoQuestionType in the editor, like the Cloud registry will.
const DemoTextQuestion = () => (
  <div className="demo-text-question">
    <input
      type="text"
      className="form-control"
      placeholder="Demo text answer (plugin component)"
      aria-label="Demo text answer"
      disabled
    />
  </div>
)

export const pluginRegistry = {
  // eg: [PLUGIN_SLOTS.TOP_BAR_RIGHT]: ACustomComponent, // will render ACustomComponent in the top bar right slot
  [PLUGIN_SLOTS.QUESTION_TYPES]: {
    demo_text: {
      view: DemoTextQuestion,
      edit: DemoTextQuestion,
      preview: DemoTextQuestion,
      category: 'text',
    },
  },
}
