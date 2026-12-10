// The subquestions the question keeps with a new type that has subquestions: The
// server deletes those on a scale the new type doesn't have, e.g. the columns of an
// Array (numbers) changed to Multiple choice. For a type without subquestions, or
// unknown scales, the list is returned unchanged.
export const getSubquestionsOfType = (
  subquestionScales = {},
  newType,
  subquestions = []
) => {
  const scales = subquestionScales[newType]
  if (!scales) {
    return subquestions
  }

  return subquestions.filter((subquestion) => +subquestion.scaleId < scales)
}
