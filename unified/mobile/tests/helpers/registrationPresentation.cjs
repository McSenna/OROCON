// Old protocol tests substitute presentation only; dedicated recovery tests render it.
const React = require('react');
const frame = { RegistrationFrame: ({ children, step }) => React.createElement('RegistrationFrame', { step }, children) };
module.exports = {
  '../registrationIntake/original/ManualFacePhoto': { ManualFacePhoto: p => React.createElement('ManualFacePhoto', p) },
  '../registrationIntake/original/RegistrationFrame': frame,
  './original/RegistrationFrame': frame,
  '../registrationIntake/original/registrationStyles': { styles: {} },
  '@expo/vector-icons': { Ionicons: 'Icon' },
};
