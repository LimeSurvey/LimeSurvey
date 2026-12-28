import { getQuestionTypeInfo } from 'components/QuestionTypes'

const typesWithSubquestions = [
  getQuestionTypeInfo().ARRAY.type,
  getQuestionTypeInfo().ARRAY_TEXT.type,
  getQuestionTypeInfo().ARRAY_NUMBERS.type,
  getQuestionTypeInfo().ARRAY_COLUMN.type,
  getQuestionTypeInfo().ARRAY_DUAL_SCALE.type,
  getQuestionTypeInfo().MULTIPLE_CHOICE.type,
  getQuestionTypeInfo().MULTIPLE_CHOICE_WITH_COMMENTS.type,
  getQuestionTypeInfo().MULTIPLE_SHORT_TEXTS.type,
  getQuestionTypeInfo().MULTIPLE_NUMERICAL_INPUTS.type,
  getQuestionTypeInfo().RANKING.type,
]

export const hasSubquestions = (questionType) =>
  typesWithSubquestions.includes(questionType)
