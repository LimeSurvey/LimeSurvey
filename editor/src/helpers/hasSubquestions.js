import { getQuestionTypeInfo } from 'components/QuestionTypes'

const typesWithSubquestions = [
  getQuestionTypeInfo().ARRAY.type,
  getQuestionTypeInfo().ARRAY_TEXT.type,
  getQuestionTypeInfo().ARRAY_NUMBERS.type,
  getQuestionTypeInfo().ARRAY_COLUMN.type,
  getQuestionTypeInfo().ARRAY_DUAL_SCALE.type,
  getQuestionTypeInfo().FIVE_POINT_CHOICE.type,
  getQuestionTypeInfo().TEN_POINT_CHOICE.type,
  getQuestionTypeInfo().INCREASE_SAME_DECREASE.type,
  getQuestionTypeInfo().YES_NO_UNCERTAIN.type,
  getQuestionTypeInfo().MULTIPLE_CHOICE.type,
  getQuestionTypeInfo().MULTIPLE_CHOICE_WITH_COMMENTS.type,
  getQuestionTypeInfo().MULTIPLE_SHORT_TEXTS.type,
  getQuestionTypeInfo().MULTIPLE_NUMERICAL_INPUTS.type,
  getQuestionTypeInfo().RANKING.type,
]

export const hasSubquestions = (questionType) =>
  typesWithSubquestions.includes(questionType)
